<?php

namespace App\Http\Controllers\Offline;

use App\Enums\TransactionType;
use App\Http\Controllers\Controller;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Enterprise;
use App\Models\FinancialTransaction;
use App\Services\Bookkeeping\TransactionCategoryCatalog;
use App\Support\OfflinePolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class OfflineController extends Controller
{
    public function index()
    {
        return Inertia::render('Offline/Index');
    }

    public function session(Request $request)
    {
        return response()->json(['scope' => OfflinePolicy::scope($request->user()), 'authorization' => OfflinePolicy::authorization($request->user()), 'csrf' => csrf_token(), 'version' => app(HandleInertiaRequests::class)->version($request)])
            ->header('Cache-Control', 'no-store');
    }

    public function reportData(Request $request, Enterprise $enterprise, TransactionCategoryCatalog $catalog)
    {
        Gate::authorize('reports.view', $enterprise);
        $transactions = FinancialTransaction::query()->posted()->where('enterprise_id', $enterprise->id)
            ->with('settlements')->orderBy('id')->limit(20001)->get();
        $complete = $transactions->count() <= 20000;

        return response()->json([
            'complete' => $complete,
            'saved_at' => now()->toIso8601String(),
            'enterprise' => ['public_id' => $enterprise->public_id, 'business_name' => $enterprise->business_name],
            'types' => collect(TransactionType::cases())->mapWithKeys(fn ($type) => [$type->value => $type->label()]),
            // Labels for saved records, so deactivated categories still display.
            'categories' => collect(TransactionType::cases())
                ->mapWithKeys(fn (TransactionType $type) => [$type->value => $catalog->labelsForType($type->value)]),
            'transactions' => $complete ? $transactions->map(fn ($t) => [
                'status' => $t->status->value, 'type' => $t->type->value, 'category' => $t->category,
                'amount' => $t->amount, 'currency' => $t->currency, 'date' => $t->transaction_date->toDateString(),
                'counterparty' => $t->counterparty,
                'settlements' => $t->settlements->map(fn ($s) => ['date' => $s->settlement_date->toDateString(), 'amount' => $s->amount]),
            ]) : [],
        ])->header('Cache-Control', 'no-store');
    }

    public function assets()
    {
        $path = public_path('build/manifest.json');
        abort_unless(is_file($path), 503);
        $manifest = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        $assets = ['/offline.html', '/offline-core.js', '/offline-reports.js', '/pwa-install-capture.js', '/manifest.webmanifest', '/icons/icon-192-v3.png', '/icons/icon-512-v3.png'];
        foreach ($manifest as $entry) {
            foreach ([$entry['file'], ...($entry['css'] ?? []), ...($entry['assets'] ?? [])] as $file) {
                $assets[] = '/build/'.$file;
            }
        }
        // Self-hosted fonts are referenced by app.css, outside Vite's manifest.
        foreach (glob(public_path('fonts/*/*')) ?: [] as $font) {
            if (is_file($font)) {
                $assets[] = '/'.substr($font, strlen(public_path()) + 1);
            }
        }

        // Include offline runtime scripts so a SW-only fix still busts beacon-static-* caches.
        $runtime = [
            $path,
            public_path('offline-core.js'),
            public_path('offline-reports.js'),
            public_path('sw.js'),
        ];
        $version = hash('sha256', implode('|', array_map(
            static fn (string $file): string => is_file($file) ? (string) hash_file('sha256', $file) : '',
            $runtime,
        )));

        return response()->json(['version' => $version, 'assets' => array_values(array_unique($assets))])->header('Cache-Control', 'no-store');
    }
}
