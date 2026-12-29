<?php

namespace App\Services\FinancialReports;

use App\Enums\TransactionType;
use App\Models\Enterprise;
use App\Models\FinancialTransaction;
use App\Models\TransactionSettlement;
use App\Services\Bookkeeping\TransactionCategoryCatalog;
use App\Support\Locale;
use App\Support\Money;
use App\Support\UiTranslations;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Deterministic financial reports calculated from stored, posted records.
 *
 * Documented rules (see docs in each method):
 * - Only POSTED transactions count. Superseded (corrected) originals and
 *   their settlements are excluded, so corrections never double count.
 * - Settlements are cash movements only; they never add revenue/expense.
 * - Totals are shown per original currency. A separate SYP summary converts USD
 *   with the average recorded exchange rate up to the report end date and shows tax.
 * - The user chooses accrual or cash basis for the income statement (default accrual).
 *   Accrual includes unpaid transactions; cash counts actual payments.
 * - Report periods are any user-chosen date range. Closed periods are noted.
 *
 * TODO: BUSINESS DECISION REQUIRED
 * - Opening-balance handling (currently: none; cash flow shows movements only).
 */
class FinancialReportService
{
    /** Report keys → Arabic default labels (kept for validation / backwards compatibility). */
    public const REPORTS = [
        'income_statement' => 'قائمة الدخل (الأرباح والخسائر)',
        'cash_flow' => 'ملخص التدفق النقدي',
        'sales' => 'تقرير المبيعات',
        'expenses' => 'تقرير المصاريف',
        'receivables' => 'تقرير المبالغ المستحقة لك (الذمم المدينة)',
        'payables' => 'تقرير المبالغ المستحقة عليك (الذمم الدائنة)',
        'monthly' => 'الأداء المالي الشهري',
    ];

    public const BASES = [
        'accrual' => 'حسب تاريخ العملية (يشمل غير المدفوع)',
        'cash' => 'حسب الدفعات الفعلية',
    ];

    /**
     * Localized report option labels for the current (or given) UI locale.
     *
     * @return array<string, string>
     */
    public static function reportLabels(?string $locale = null): array
    {
        $locale = Locale::normalize($locale ?? app()->getLocale());

        return [
            'income_statement' => UiTranslations::get('reports.income_statement_full', [], $locale),
            'cash_flow' => UiTranslations::get('reports.cash_flow', [], $locale),
            'sales' => UiTranslations::get('reports.sales', [], $locale),
            'expenses' => UiTranslations::get('reports.expenses', [], $locale),
            'receivables' => UiTranslations::get('reports.receivables_full', [], $locale),
            'payables' => UiTranslations::get('reports.payables_full', [], $locale),
            'monthly' => UiTranslations::get('reports.monthly', [], $locale),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function basisLabels(?string $locale = null): array
    {
        $locale = Locale::normalize($locale ?? app()->getLocale());

        return [
            'accrual' => UiTranslations::get('reports.basis_accrual', [], $locale),
            'cash' => UiTranslations::get('reports.basis_cash', [], $locale),
        ];
    }

    public function generate(string $key, Enterprise $enterprise, CarbonImmutable $from, CarbonImmutable $to, string $basis = 'accrual'): FinancialReport
    {
        if (! array_key_exists($key, self::REPORTS) || ! array_key_exists($basis, self::BASES)) {
            throw new InvalidArgumentException('Unknown report or basis.');
        }

        $reports = self::reportLabels();
        $bases = self::basisLabels();
        $period = $from->toDateString().' — '.$to->toDateString();

        $salesTitle = UiTranslations::get('reports.section_sales_income');
        $expensesTitle = UiTranslations::get('reports.section_purchases_expenses');

        $sections = match ($key) {
            'income_statement' => $this->incomeStatement($enterprise, $from, $to, $basis),
            'cash_flow' => $this->cashFlow($enterprise, $from, $to),
            'sales' => $this->byCategory($enterprise, $from, $to, [TransactionType::Sale, TransactionType::Income], $salesTitle),
            'expenses' => $this->byCategory($enterprise, $from, $to, [TransactionType::Purchase, TransactionType::Expense], $expensesTitle),
            'receivables' => $this->outstanding($enterprise, $to, true),
            'payables' => $this->outstanding($enterprise, $to, false),
            'monthly' => $this->monthly($enterprise, $from, $to),
        };

        $cashBasis = in_array($key, ['cash_flow'], true) || ($key === 'income_statement' && $basis === 'cash');
        $hasRows = collect($sections)->contains(fn ($section) => $section['rows'] !== []);
        if ($hasRows && ! in_array($key, ['receivables', 'payables'], true)) {
            $sections = array_merge($sections, $this->conversionSections($enterprise, $from, $to, $cashBasis));
        }

        $notes = [UiTranslations::get('reports.note_stored_records')];
        if (\App\Models\FinancialPeriod::query()
            ->where('enterprise_id', $enterprise->id)
            ->whereNotNull('closed_at')
            ->whereDate('period_start', '<=', $to->toDateString())
            ->whereDate('period_end', '>=', $from->toDateString())
            ->exists()) {
            $notes[] = 'تتضمن هذه الفترة مدة مالية مغلقة.';
        }
        if ($key === 'income_statement') {
            $notes[] = UiTranslations::get('reports.note_basis', ['basis' => $bases[$basis]]);
        }
        if (in_array($key, ['receivables', 'payables'], true)) {
            $notes[] = UiTranslations::get('reports.note_outstanding_as_of', ['date' => $to->toDateString()]);
        }

        return new FinancialReport($key, $reports[$key], $period, $sections, $notes);
    }

    /**
     * Accrual: posted sales+income minus purchases+expenses dated in period.
     * Cash: settlements (received minus paid) dated in period.
     */
    private function incomeStatement(Enterprise $enterprise, CarbonImmutable $from, CarbonImmutable $to, string $basis): array
    {
        $totals = [];

        if ($basis === 'accrual') {
            foreach ($this->transactions($enterprise, $from, $to) as $t) {
                $this->add($totals, $t->currency, $t->type->isInflow() ? 'in' : 'out', $t->amountMinor());
            }
        } else {
            foreach ($this->settlements($enterprise, $from, $to) as $s) {
                $this->add($totals, $s->transaction->currency, $s->transaction->type->isInflow() ? 'in' : 'out', Money::toMinor((string) $s->amount));
            }
        }

        return [$this->section('الملخص', ['العملة', 'الإيرادات', 'المصاريف والمشتريات', 'صافي الربح أو الخسارة'], $this->inOutRows($totals))];
    }

    /** Cash received / paid by settlement date (no opening balance). */
    private function cashFlow(Enterprise $enterprise, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $totals = [];
        foreach ($this->settlements($enterprise, $from, $to) as $s) {
            $this->add($totals, $s->transaction->currency, $s->transaction->type->isInflow() ? 'in' : 'out', Money::toMinor((string) $s->amount));
        }

        return [$this->section('حركة النقد', ['العملة', 'النقد الداخل', 'النقد الخارج', 'صافي الحركة'], $this->inOutRows($totals))];
    }

    /**
     * @param  list<TransactionType>  $types
     */
    private function byCategory(Enterprise $enterprise, CarbonImmutable $from, CarbonImmutable $to, array $types, string $title): array
    {
        $groups = [];
        $catalog = app(TransactionCategoryCatalog::class);
        foreach ($this->transactions($enterprise, $from, $to) as $t) {
            if (! in_array($t->type, $types, true)) {
                continue;
            }
            $label = $catalog->label($t->type->value, $t->category);
            $k = $t->currency.'|'.$t->type->label().'|'.$label;
            $groups[$k] ??= ['count' => 0, 'amount' => 0, 'outstanding' => 0];
            $groups[$k]['count']++;
            $groups[$k]['amount'] += $t->amountMinor();
            $groups[$k]['outstanding'] += $t->outstandingMinor();
        }
        ksort($groups);

        $rows = [];
        foreach ($groups as $k => $g) {
            [$currency, $type, $label] = explode('|', $k);
            $rows[] = [$currency, $type, $label, (string) $g['count'], Money::fromMinor($g['amount']), Money::fromMinor($g['amount'] - $g['outstanding']), Money::fromMinor($g['outstanding'])];
        }

        return [$this->section($title, ['العملة', 'النوع', 'التصنيف', 'عدد العمليات', 'المبلغ', 'المدفوع', 'المتبقي'], $rows)];
    }

    /** Open balances of posted transactions dated up to $asOf. */
    private function outstanding(Enterprise $enterprise, CarbonImmutable $asOf, bool $inflow): array
    {
        $rows = [];
        $totals = [];

        $transactions = FinancialTransaction::query()
            ->posted()
            ->where('enterprise_id', $enterprise->id)
            ->whereIn('type', $inflow ? ['sale', 'income'] : ['purchase', 'expense'])
            ->whereDate('transaction_date', '<=', $asOf->toDateString())
            ->with(['settlements' => fn ($q) => $q->whereDate('settlement_date', '<=', $asOf->toDateString())])
            ->orderBy('transaction_date')
            ->get();

        foreach ($transactions as $t) {
            $left = $t->outstandingMinor();
            if ($left <= 0) {
                continue;
            }
            $rows[] = [$t->transaction_date->toDateString(), $t->counterparty ?? '—', $t->type->label(), $t->currency, Money::fromMinor($t->amountMinor()), Money::fromMinor($left)];
            $totals[$t->currency] = ($totals[$t->currency] ?? 0) + $left;
        }

        ksort($totals);
        $totalRows = array_map(fn ($c, $v) => [$c, Money::fromMinor($v)], array_keys($totals), $totals);

        return [
            $this->section('المجموع حسب العملة', ['العملة', 'المبلغ المتبقي'], $totalRows),
            $this->section('التفاصيل', ['التاريخ', 'الجهة', 'النوع', 'العملة', 'المبلغ الأصلي', 'المتبقي'], $rows),
        ];
    }

    private function monthly(Enterprise $enterprise, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $data = [];
        foreach ($this->transactions($enterprise, $from, $to) as $t) {
            $k = $t->transaction_date->format('Y-m').'|'.$t->currency;
            $data[$k] ??= ['in' => 0, 'out' => 0, 'cash_in' => 0, 'cash_out' => 0];
            $data[$k][$t->type->isInflow() ? 'in' : 'out'] += $t->amountMinor();
        }
        foreach ($this->settlements($enterprise, $from, $to) as $s) {
            $k = $s->settlement_date->format('Y-m').'|'.$s->transaction->currency;
            $data[$k] ??= ['in' => 0, 'out' => 0, 'cash_in' => 0, 'cash_out' => 0];
            $data[$k][$s->transaction->type->isInflow() ? 'cash_in' : 'cash_out'] += Money::toMinor((string) $s->amount);
        }
        ksort($data);

        $rows = [];
        foreach ($data as $k => $v) {
            [$month, $currency] = explode('|', $k);
            $rows[] = [$month, $currency, Money::fromMinor($v['in']), Money::fromMinor($v['out']), Money::fromMinor($v['in'] - $v['out']), Money::fromMinor($v['cash_in']), Money::fromMinor($v['cash_out'])];
        }

        return [$this->section('حسب الشهر', ['الشهر', 'العملة', 'الإيرادات', 'المصاريف والمشتريات', 'الصافي', 'النقد الداخل', 'النقد الخارج'], $rows)];
    }

    /** @return Collection<int, FinancialTransaction> */
    private function transactions(Enterprise $enterprise, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return FinancialTransaction::query()
            ->posted()
            ->where('enterprise_id', $enterprise->id)
            ->whereDate('transaction_date', '>=', $from->toDateString())
            ->whereDate('transaction_date', '<=', $to->toDateString())
            ->with('settlements')
            ->get();
    }

    /** @return Collection<int, TransactionSettlement> */
    private function settlements(Enterprise $enterprise, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return TransactionSettlement::query()
            ->active()
            ->whereHas('transaction', fn ($q) => $q->posted()->where('enterprise_id', $enterprise->id))
            ->whereDate('settlement_date', '>=', $from->toDateString())
            ->whereDate('settlement_date', '<=', $to->toDateString())
            ->with('transaction')
            ->get();
    }

    /**
     * Monthly reports use the average exchange rate as of the report date.
     * Original amounts stay visible per currency.
     *
     * @return list<array{title: string, columns: list<string>, rows: list<list<string>>}>
     */
    private function conversionSections(Enterprise $enterprise, CarbonImmutable $from, CarbonImmutable $to, bool $cashBasis = false): array
    {
        $rates = FinancialTransaction::query()
            ->posted()
            ->where('enterprise_id', $enterprise->id)
            ->where('currency', 'USD')
            ->whereNotNull('exchange_rate')
            ->whereDate('transaction_date', '<=', $to->toDateString())
            ->pluck('exchange_rate');

        $average = null;
        if ($rates->isNotEmpty()) {
            $sum = '0';
            foreach ($rates as $rate) {
                $sum = bcadd($sum, (string) $rate, 6);
            }
            $average = bcdiv($sum, (string) $rates->count(), 6);
        }

        $entries = [];
        if ($cashBasis) {
            foreach ($this->settlements($enterprise, $from, $to) as $settlement) {
                $entries[] = [$settlement->transaction, (string) $settlement->getAttributes()['amount']];
            }
        } else {
            foreach ($this->transactions($enterprise, $from, $to) as $transaction) {
                $entries[] = [$transaction, (string) $transaction->getAttributes()['amount']];
            }
        }

        $in = '0';
        $out = '0';
        $tax = '0';
        $missingRate = false;

        foreach ($entries as [$transaction, $amount]) {
            if ($transaction->currency === 'USD') {
                if ($average === null) {
                    $missingRate = true;
                    continue;
                }
                $amount = bcmul($amount, $average, 6);
            } elseif ($transaction->currency !== 'SYP') {
                continue;
            }

            if ($transaction->type->isInflow()) {
                $in = bcadd($in, $amount, 6);
            } else {
                $out = bcadd($out, $amount, 6);
            }

        }

        foreach ($this->transactions($enterprise, $from, $to) as $transaction) {
            if (! in_array($transaction->currency, ['SYP', 'USD'], true)) {
                continue;
            }
            $taxAmount = (string) ($transaction->getAttributes()['tax_amount'] ?? '0');
            if ($transaction->currency === 'USD') {
                if ($average === null) {
                    continue;
                }
                $taxAmount = bcmul($taxAmount, $average, 6);
            }
            $tax = bcadd($tax, $taxAmount, 6);
        }

        $rows = [
            ['متوسط سعر صرف الدولار لتاريخ التقرير', $average === null ? 'لا يوجد سعر صرف مسجل' : rtrim(rtrim(number_format((float) $average, 6, '.', ''), '0'), '.')],
            ['الإيرادات بالليرة', bcadd($in, '0', 2)],
            ['المصاريف والمشتريات بالليرة', bcadd($out, '0', 2)],
            ['الصافي بالليرة', bcsub($in, $out, 2)],
            ['الضرائب بالليرة', bcadd($tax, '0', 2)],
        ];
        if ($missingRate) {
            $rows[] = ['مبالغ بالدولار غير محولة', 'لم يُسجل سعر صرف'];
        }

        return [$this->section('الملخص بالليرة حسب متوسط سعر الصرف', ['البند', 'القيمة'], $rows)];
    }

    private function add(array &$totals, string $currency, string $side, int $minor): void
    {
        $totals[$currency] ??= ['in' => 0, 'out' => 0];
        $totals[$currency][$side] += $minor;
    }

    private function inOutRows(array $totals): array
    {
        ksort($totals);

        return array_values(array_map(
            fn ($c, $v) => [$c, Money::fromMinor($v['in']), Money::fromMinor($v['out']), Money::fromMinor($v['in'] - $v['out'])],
            array_keys($totals),
            $totals,
        ));
    }

    private function section(string $title, array $columns, array $rows): array
    {
        return ['title' => $title, 'columns' => $columns, 'rows' => array_values($rows)];
    }
}
