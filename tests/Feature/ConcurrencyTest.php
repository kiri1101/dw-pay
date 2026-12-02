<?php

use App\Actions\ProcessPayment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Assert;
use Symfony\Component\Process\Process;

covers(ProcessPayment::class);

function ccUser(string $balance): int
{
    $id = DB::table('users')->insertGetId([
        'name' => 'Awa',
        'email' => Str::lower(Str::random(12)).'@example.test',
        'password' => 'not-a-real-hash',
        'balance' => $balance,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('ledger_entries')->insert([
        'user_id' => $id,
        'payment_id' => null,
        'type' => 'OPENING',
        'amount' => $balance,
        'balance_before' => '0.0000',
        'balance_after' => $balance,
        'created_at' => now(),
    ]);

    return $id;
}

/**
 * @param  list<array{0: string, 1: string}>  $jobs  amount and idempotency key
 * @return list<array{reference: ?string, status: ?string, errors: int, exception: ?string}>
 */
function ccRace(int $userId, array $jobs): array
{
    $connection = config('database.default');
    $settings = config("database.connections.{$connection}");
    $env = [
        'APP_ENV' => 'testing',
        'APP_KEY' => (string) config('app.key'),
        'CACHE_STORE' => (string) config('cache.default'),
        'DB_CONNECTION' => (string) $connection,
        'DB_HOST' => (string) $settings['host'],
        'DB_PORT' => (string) $settings['port'],
        'DB_DATABASE' => (string) $settings['database'],
        'DB_USERNAME' => (string) $settings['username'],
        'DB_PASSWORD' => (string) $settings['password'],
    ];

    config(['database.connections.holder' => $settings]);
    $holder = DB::connection('holder');
    $processes = [];
    $waiting = 0;
    $outcomes = [];

    try {
        $holder->beginTransaction();
        $holder->select('select id from users where id = ? for no key update', [$userId]);

        foreach ($jobs as [$amount, $key]) {
            $process = new Process([PHP_BINARY, base_path('tests/Support/pay.php'), (string) $userId, $amount, $key], base_path(), $env);
            $process->setTimeout(60);
            $process->start();
            $processes[] = $process;
        }

        $deadline = microtime(true) + 10;
        do {
            $waiting = (int) DB::scalar(
                "select count(*) from pg_stat_activity where datname = current_database() and wait_event_type = 'Lock'"
            );
            if ($waiting === 2) {
                break;
            }
            usleep(100000);
        } while (microtime(true) < $deadline);

        if ($waiting === 2) {
            $holder->rollBack();
            foreach ($processes as $process) {
                $process->wait();
            }
        }

        foreach ($processes as $process) {
            $lines = array_values(array_filter(explode("\n", trim($process->getOutput()))));
            $outcomes[] = [
                'decoded' => $lines === [] ? null : json_decode((string) end($lines), true),
                'output' => $process->getOutput(),
                'error' => $process->getErrorOutput(),
            ];
        }
    } finally {
        foreach ($processes as $process) {
            if ($process->isRunning()) {
                $process->stop(1);
            }
        }
        if ($holder->transactionLevel() > 0) {
            $holder->rollBack();
        }
        DB::purge('holder');
    }

    $diagnostics = json_encode($outcomes);
    Assert::assertSame(2, $waiting, "expected 2 backends waiting on a lock within 10 seconds, saw {$waiting}; processes: {$diagnostics}");

    $results = [];
    foreach ($outcomes as $outcome) {
        Assert::assertIsArray($outcome['decoded'], "a process printed no JSON line: {$diagnostics}");
        $results[] = $outcome['decoded'];
    }

    return $results;
}

it('D: two simultaneous payments leave exactly one winner and a consistent balance', function () {
    $userId = ccUser('100000');

    $results = ccRace($userId, [['80000', (string) Str::uuid()], ['50000', (string) Str::uuid()]]);

    $statuses = [$results[0]['status'], $results[1]['status']];
    sort($statuses);
    expect($statuses)->toBe(['COMPLETED', 'FAILED']);

    $eightyWon = $results[0]['status'] === 'COMPLETED';
    $balance = DB::table('users')->where('id', $userId)->value('balance');
    expect($balance)->toBe($eightyWon ? '20000.0000' : '50000.0000');

    $debits = DB::table('ledger_entries')->where('user_id', $userId)->where('type', 'DEBIT')->get();
    expect($debits)->toHaveCount(1);
    expect($debits[0]->amount)->toBe($eightyWon ? '80000.0000' : '50000.0000');
    expect($debits[0]->balance_before)->toBe('100000.0000');
    expect($debits[0]->balance_after)->toBe($balance);

    $payments = DB::table('payments')->where('user_id', $userId)->orderBy('id')->get();
    expect($payments)->toHaveCount(2);
    expect($payments->pluck('status')->sort()->values()->all())->toBe(['COMPLETED', 'FAILED']);
    expect($payments->firstWhere('status', 'FAILED')->failure_code)->toBe('INSUFFICIENT_FUNDS');
});

it('D: the same key from two processes debits once and logs no error', function () {
    $userId = ccUser('100000');
    $key = (string) Str::uuid();

    $results = ccRace($userId, [['30000', $key], ['30000', $key]]);

    expect($results[0]['reference'])->not->toBeNull();
    expect($results[1]['reference'])->toBe($results[0]['reference']);
    expect($results[0]['status'])->toBe('COMPLETED');
    expect($results[1]['status'])->toBe('COMPLETED');
    expect($results[0]['errors'])->toBe(0);
    expect($results[1]['errors'])->toBe(0);
    expect(DB::table('users')->where('id', $userId)->value('balance'))->toBe('70000.0000');
    expect(DB::table('ledger_entries')->where('user_id', $userId)->where('type', 'DEBIT')->count())->toBe(1);
    expect(DB::table('payments')->where('user_id', $userId)->count())->toBe(1);
});
