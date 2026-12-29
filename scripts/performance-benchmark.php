<?php

/*
 * Performance benchmark for a 200-SME dataset.
 *
 * Run only against a disposable database that was migrated and seeded with DemoSeeder:
 *   php scripts/performance-benchmark.php [enterprises=200] [months=12] [runs=5]
 * Keep runs below 30 so the report export rate limit is not reached.
 *
 * The script clones the demo enterprise's records for each synthetic SME, then times
 * in-process page requests for every role and reports median latency and query counts.
 */

use App\Enums\UserRole;
use App\Models\Enterprise;
use App\Models\User;
use Database\Seeders\DemoEnterpriseSeeder;
use Database\Seeders\DemoUsersSeeder;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// Inertia devtools records every request locally and distorts timings.
$_SERVER['INERTIA_DEVTOOLS_ENABLED'] = $_ENV['INERTIA_DEVTOOLS_ENABLED'] = 'false';
putenv('INERTIA_DEVTOOLS_ENABLED=false');

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (! app()->environment(['local', 'staging'])) {
    fwrite(STDERR, "The benchmark runs only when APP_ENV is local or staging.\n");
    exit(1);
}

$target = (int) ($argv[1] ?? 200);
$months = (int) ($argv[2] ?? 12);
$runs = (int) ($argv[3] ?? 5);

$source = DemoEnterpriseSeeder::enterprise();
$sme = DemoUsersSeeder::user(UserRole::SmeUser);
$advisor = DemoUsersSeeder::user(UserRole::BeaconAdvisor);
$admin = DemoUsersSeeder::user(UserRole::BeaconAdmin);

$rows = fn (string $table, string $column, int $id) => DB::table($table)->where($column, $id)->get()->map(fn ($r) => (array) $r)->all();
$clone = function (string $table, array $row, array $changes): int {
    unset($row['id']);
    if (array_key_exists('public_id', $row)) {
        $row['public_id'] = (string) Str::ulid();
    }

    return (int) DB::table($table)->insertGetId(array_merge($row, $changes));
};

$template = [
    'enterprise' => $rows('enterprises', 'id', $source->id)[0],
    'user' => $rows('users', 'id', $sme->id)[0],
    'transactions' => $rows('financial_transactions', 'enterprise_id', $source->id),
    'documents' => $rows('documents', 'enterprise_id', $source->id),
    'compliance' => $rows('enterprise_compliance_records', 'enterprise_id', $source->id),
    'advisory' => $rows('advisory_activities', 'enterprise_id', $source->id),
    'followups' => $rows('follow_up_actions', 'enterprise_id', $source->id),
    'assessments' => $rows('readiness_assessments', 'enterprise_id', $source->id),
    'referrals' => $rows('referrals', 'enterprise_id', $source->id),
    'subscriptions' => $rows('enterprise_subscriptions', 'enterprise_id', $source->id),
];
$settlements = [];
foreach ($template['transactions'] as $t) {
    $settlements[$t['id']] = $rows('transaction_settlements', 'financial_transaction_id', $t['id']);
}

$existing = Enterprise::query()->count();
$locations = ['damascus', 'rural_damascus', 'daraa'];
for ($i = $existing + 1; $i <= $target; $i++) {
    DB::transaction(function () use ($i, $template, $settlements, $rows, $clone, $advisor, $months, $locations) {
        $userId = $clone('users', $template['user'], ['email' => "perf{$i}@beacon.test", 'name' => "Perf SME {$i}", 'remember_token' => null]);
        $enterpriseId = $clone('enterprises', $template['enterprise'], [
            'business_name' => "منشأة أداء {$i}",
            'location' => $locations[$i % 3],
            'contact_email' => "perf{$i}@beacon.test",
        ]);
        $now = now();
        DB::table('enterprise_members')->insert(['enterprise_id' => $enterpriseId, 'user_id' => $userId, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('advisor_assignments')->insert(['enterprise_id' => $enterpriseId, 'user_id' => $advisor->id, 'created_at' => $now, 'updated_at' => $now]);

        $count = count($template['transactions']);
        for ($n = 0; $n < $count * max(1, intdiv($months, 2)); $n++) {
            $t = $template['transactions'][$n % $count];
            $shift = intdiv($n, $count) * 2;
            $txId = $clone('financial_transactions', $t, [
                'enterprise_id' => $enterpriseId,
                'created_by' => $userId,
                'client_draft_id' => null,
                'client_draft_hash' => null,
                'corrects_transaction_id' => null,
                'transaction_date' => Carbon::parse($t['transaction_date'])->subMonthsNoOverflow($shift)->toDateString(),
            ]);
            foreach ($settlements[$t['id']] as $s) {
                $clone('transaction_settlements', $s, [
                    'financial_transaction_id' => $txId,
                    'created_by' => $userId,
                    'settlement_date' => Carbon::parse($s['settlement_date'])->subMonthsNoOverflow($shift)->toDateString(),
                ]);
            }
        }
        foreach ($template['documents'] as $d) {
            $clone('documents', $d, ['enterprise_id' => $enterpriseId, 'uploaded_by' => $userId, 'financial_transaction_id' => null]);
        }
        foreach ($template['compliance'] as $c) {
            $clone('enterprise_compliance_records', $c, ['enterprise_id' => $enterpriseId]);
        }
        foreach ($template['subscriptions'] as $s) {
            $clone('enterprise_subscriptions', $s, ['enterprise_id' => $enterpriseId]);
        }
        $activityId = null;
        foreach ($template['advisory'] as $a) {
            $activityId = $clone('advisory_activities', $a, ['enterprise_id' => $enterpriseId]);
        }
        foreach ($template['followups'] as $f) {
            $clone('follow_up_actions', $f, ['enterprise_id' => $enterpriseId, 'advisory_activity_id' => $activityId, 'responsible_user_id' => $userId]);
        }
        $assessmentId = null;
        foreach ($template['assessments'] as $a) {
            $assessmentId = $clone('readiness_assessments', $a, ['enterprise_id' => $enterpriseId]);
            foreach ($rows('readiness_assessment_results', 'readiness_assessment_id', $a['id']) as $r) {
                $clone('readiness_assessment_results', $r, ['readiness_assessment_id' => $assessmentId]);
            }
            foreach ($rows('readiness_assessment_snapshots', 'readiness_assessment_id', $a['id']) as $s) {
                $clone('readiness_assessment_snapshots', $s, ['readiness_assessment_id' => $assessmentId, 'enterprise_id' => $enterpriseId, 'previous_snapshot_id' => null]);
            }
        }
        foreach ($template['referrals'] as $r) {
            $referralId = $clone('referrals', $r, ['enterprise_id' => $enterpriseId, 'readiness_assessment_id' => $assessmentId]);
            foreach ($rows('referral_consents', 'referral_id', $r['id']) as $c) {
                $clone('referral_consents', $c, ['referral_id' => $referralId, 'enterprise_id' => $enterpriseId, 'granted_by' => $userId]);
            }
            foreach ($rows('referral_status_changes', 'referral_id', $r['id']) as $c) {
                $clone('referral_status_changes', $c, ['referral_id' => $referralId]);
            }
        }
    });
}

// A random SME lets several benchmark processes run side by side without sharing one user's rate limit.
$sampleUser = User::query()->where('email', 'like', 'perf%@beacon.test')->inRandomOrder()->first() ?? $sme;
$sample = Enterprise::query()->whereHas('members', fn ($q) => $q->whereKey($sampleUser->id))->firstOrFail();
$e = '/enterprises/'.$sample->public_id;
$year = 'from='.now()->subYear()->toDateString().'&to='.now()->toDateString();

$pages = [
    ['sme', $sampleUser, '/dashboard/sme'],
    ['sme', $sampleUser, $e],
    ['sme', $sampleUser, $e.'/transactions'],
    ['sme', $sampleUser, $e.'/reports?'.$year],
    ['sme', $sampleUser, $e.'/reports?report=monthly&'.$year],
    ['sme', $sampleUser, $e.'/reports?report=cash_flow&'.$year],
    ['sme', $sampleUser, $e.'/reports/export/xlsx?'.$year],
    ['sme', $sampleUser, $e.'/documents'],
    ['sme', $sampleUser, $e.'/compliance'],
    ['sme', $sampleUser, $e.'/readiness'],
    ['sme', $sampleUser, $e.'/referrals'],
    ['sme', $sampleUser, '/subscription'],
    ['advisor', $advisor, '/dashboard/beacon'],
    ['advisor', $advisor, '/enterprises'],
    ['advisor', $advisor, $e.'/advisory'],
    ['advisor', $advisor, $e.'/mfi-matching'],
    ['admin', $admin, '/dashboard/beacon'],
    ['admin', $admin, '/dashboard/beacon/export/csv'],
    ['admin', $admin, '/enterprises'],
    ['admin', $admin, '/users'],
    ['admin', $admin, '/admin/subscriptions'],
    ['admin', $admin, '/admin/audit-logs'],
    ['mfi', DemoUsersSeeder::user(UserRole::MfiUser), '/mfi/referrals'],
    ['tech', DemoUsersSeeder::user(UserRole::TechnicalAdmin), '/operations/security'],
];

printf("Driver: %s | Enterprises: %d | Users: %d | Transactions: %d | Settlements: %d\n",
    DB::getDriverName(), Enterprise::count(), User::count(),
    DB::table('financial_transactions')->count(), DB::table('transaction_settlements')->count());

$queries = 0;
DB::listen(function () use (&$queries) {
    $queries++;
});

$failed = false;
foreach ($pages as [$role, $user, $url]) {
    $times = [];
    $status = 0;
    for ($r = 0; $r <= $runs; $r++) {
        $app->forgetScopedInstances();
        Auth::forgetGuards();
        Auth::guard('web')->setUser(User::query()->findOrFail($user->id));
        $queries = 0;
        $start = hrtime(true);
        $request = Request::create($url, 'GET');
        $response = $kernel->handle($request);
        $elapsed = (hrtime(true) - $start) / 1e6;
        $kernel->terminate($request, $response);
        $status = $response->getStatusCode();
        if ($r > 0) {
            $times[] = $elapsed;
        }
    }
    sort($times);
    $median = $times[intdiv(count($times), 2)];
    $failed = $failed || $status >= 400;
    printf("%-8s %3d %8.0f ms %5d queries  %s\n", $role, $status, $median, $queries, str_replace($sample->public_id, '{sme}', $url));
}

exit($failed ? 1 : 0);
