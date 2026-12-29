<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinancialPeriod extends Model
{
    protected $fillable = ['enterprise_id', 'period_start', 'period_end', 'closed_at', 'closed_by'];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'closed_at' => 'datetime',
        ];
    }

    public function enterprise(): BelongsTo
    {
        return $this->belongsTo(Enterprise::class);
    }

    public static function isClosed(int $enterpriseId, string $date): bool
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('financial_periods')) {
            return false;
        }

        return self::query()
            ->where('enterprise_id', $enterpriseId)
            ->whereNotNull('closed_at')
            ->whereDate('period_start', '<=', $date)
            ->whereDate('period_end', '>=', $date)
            ->exists();
    }
}
