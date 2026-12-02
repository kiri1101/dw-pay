<?php

use App\Actions\ProcessPayment;
use App\Enums\FailureCode;
use App\Enums\PaymentStatus;
use App\Exceptions\IdempotencyConflict;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

covers(ProcessPayment::class);

afterEach(function () {
    ppDropTriggers();
});

function ppUser(string $balance): User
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

    return User::query()->findOrFail($id);
}

function ppPay(User $user, string $amount, ?string $description, string $key): mixed
{
    return app(ProcessPayment::class)->handle($user, BigDecimal::of($amount), $description, $key, '690000001', 'Brice Talla');
}

function ppKey(): string
{
    return (string) Str::uuid();
}

function ppBalance(User $user): string
{
    return (string) DB::table('users')->where('id', $user->id)->value('balance');
}

function ppDebits(User $user): int
{
    return DB::table('ledger_entries')->where('user_id', $user->id)->where('type', 'DEBIT')->count();
}

function ppPayments(User $user): int
{
    return DB::table('payments')->where('user_id', $user->id)->count();
}

function ppInstallDebitTrigger(): void
{
    DB::unprepared(
        'CREATE FUNCTION pp_fail_debit() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN RAISE EXCEPTION \'forced debit failure\'; END; $$'
    );
    DB::unprepared(
        'CREATE TRIGGER pp_fail_debit BEFORE INSERT ON ledger_entries FOR EACH ROW WHEN (NEW.type = \'DEBIT\') EXECUTE FUNCTION pp_fail_debit()'
    );
}

function ppInstallPaymentUpdateTrigger(): void
{
    DB::unprepared(
        'CREATE FUNCTION pp_fail_payment_update() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN RAISE EXCEPTION \'forced payment update failure\'; END; $$'
    );
    DB::unprepared(
        'CREATE TRIGGER pp_fail_payment_update BEFORE UPDATE ON payments FOR EACH ROW EXECUTE FUNCTION pp_fail_payment_update()'
    );
}

function ppDropTriggers(): void
{
    DB::unprepared('DROP TRIGGER IF EXISTS pp_fail_debit ON ledger_entries');
    DB::unprepared('DROP FUNCTION IF EXISTS pp_fail_debit()');
    DB::unprepared('DROP TRIGGER IF EXISTS pp_fail_payment_update ON payments');
    DB::unprepared('DROP FUNCTION IF EXISTS pp_fail_payment_update()');
}

it('A: pays from the balance, writes one DEBIT and completes', function () {
    $user = ppUser('100000');

    $payment = ppPay($user, '30000', 'Loyer', ppKey());

    expect($payment->status)->toBe(PaymentStatus::Completed);
    expect(ppBalance($user))->toBe('70000.0000');
    $row = DB::table('payments')->where('user_id', $user->id)->first();
    expect($row)->not->toBeNull();
    expect($row->status)->toBe('COMPLETED');
    expect($row->amount)->toBe('30000.0000');
    expect($row->processed_at)->not->toBeNull();
    expect($row->failure_code)->toBeNull();
    expect($row->reference)->toMatch('/^PAY-[0-9A-HJKMNP-TV-Z]{26}$/');
    expect($payment->reference)->toBe($row->reference);

    $debits = DB::table('ledger_entries')->where('user_id', $user->id)->where('type', 'DEBIT')->get();
    expect($debits)->toHaveCount(1);
    expect($debits[0]->payment_id)->toBe($row->id);
    expect($debits[0]->amount)->toBe('30000.0000');
    expect($debits[0]->balance_before)->toBe('100000.0000');
    expect($debits[0]->balance_after)->toBe('70000.0000');
});

it('B: fails with INSUFFICIENT_FUNDS and keeps the balance', function () {
    $user = ppUser('20000');

    $payment = ppPay($user, '35000', null, ppKey());

    expect($payment->status)->toBe(PaymentStatus::Failed);
    expect($payment->failure_code)->toBe(FailureCode::InsufficientFunds);
    expect(ppBalance($user))->toBe('20000.0000');
    expect(ppDebits($user))->toBe(0);
    $row = DB::table('payments')->where('user_id', $user->id)->first();
    expect($row)->not->toBeNull();
    expect($row->status)->toBe('FAILED');
    expect($row->failure_code)->toBe('INSUFFICIENT_FUNDS');
    expect($row->processed_at)->not->toBeNull();
});

it('settles exactly at the decimal boundaries', function (string $balance, string $amount, string $remaining) {
    $user = ppUser($balance);

    $payment = ppPay($user, $amount, null, ppKey());

    expect($payment->status)->toBe(PaymentStatus::Completed);
    expect(ppBalance($user))->toBe($remaining);
    expect(ppDebits($user))->toBe(1);
})->with([
    'balance equal to amount' => ['7.8', '7.8', '0.0000'],
    'four decimals' => ['100', '19.4425', '80.5575'],
]);

it('C: the same key twice returns the same payment and debits once', function () {
    $user = ppUser('100000');
    $key = ppKey();

    $first = ppPay($user, '30000', 'Loyer', $key);
    $second = ppPay($user, '30000', 'Loyer', $key);

    expect($first->id)->not->toBeNull();
    expect($second->id)->toBe($first->id);
    expect($second->status)->toBe(PaymentStatus::Completed);
    expect(ppPayments($user))->toBe(1);
    expect(ppDebits($user))->toBe(1);
    expect(ppBalance($user))->toBe('70000.0000');
});

it('C: the same key with another amount is a conflict and changes nothing', function () {
    $user = ppUser('100000');
    $key = ppKey();
    ppPay($user, '30000', 'Loyer', $key);

    expect(fn () => ppPay($user, '40000', 'Loyer', $key))->toThrow(IdempotencyConflict::class);

    expect(ppBalance($user))->toBe('70000.0000');
    expect(ppDebits($user))->toBe(1);
    expect(ppPayments($user))->toBe(1);
});

it('C: the same key with another description is a conflict and changes nothing', function () {
    $user = ppUser('100000');
    $key = ppKey();
    ppPay($user, '30000', 'Loyer', $key);

    expect(fn () => ppPay($user, '30000', 'Courses', $key))->toThrow(IdempotencyConflict::class);

    expect(ppBalance($user))->toBe('70000.0000');
    expect(ppDebits($user))->toBe(1);
    expect(DB::table('payments')->where('user_id', $user->id)->value('description'))->toBe('Loyer');
});

it('C: an equivalent amount or an absent description is the same request', function (string $firstAmount, ?string $firstDescription, string $secondAmount, ?string $secondDescription) {
    $user = ppUser('100000');
    $key = ppKey();

    $first = ppPay($user, $firstAmount, $firstDescription, $key);
    $second = ppPay($user, $secondAmount, $secondDescription, $key);

    expect($first->id)->not->toBeNull();
    expect($second->id)->toBe($first->id);
    expect(ppPayments($user))->toBe(1);
    expect(ppDebits($user))->toBe(1);
})->with([
    'trailing zero' => ['7.8', null, '7.80', null],
    'null twice' => ['30000', null, '30000', null],
    'empty versus null' => ['30000', null, '30000', ''],
]);

it('C: the same key from another user is independent', function () {
    $awa = ppUser('100000');
    $brice = ppUser('100000');
    $key = ppKey();

    $a = ppPay($awa, '30000', null, $key);
    $b = ppPay($brice, '30000', null, $key);

    expect($a->id)->not->toBeNull();
    expect($b->id)->not->toBe($a->id);
    expect($b->status)->toBe(PaymentStatus::Completed);
    expect(ppBalance($awa))->toBe('70000.0000');
    expect(ppBalance($brice))->toBe('70000.0000');
    expect(ppDebits($awa))->toBe(1);
    expect(ppDebits($brice))->toBe(1);
});

it('C: a replayed FAILED payment stays FAILED even when funds now suffice', function () {
    $user = ppUser('20000');
    $key = ppKey();
    ppPay($user, '35000', null, $key);
    DB::table('users')->where('id', $user->id)->update(['balance' => '100000']);

    $replayed = ppPay($user, '35000', null, $key);

    expect($replayed->status)->toBe(PaymentStatus::Failed);
    expect(DB::table('payments')->where('user_id', $user->id)->value('status'))->toBe('FAILED');
    expect(ppBalance($user))->toBe('100000.0000');
    expect(ppDebits($user))->toBe(0);
    expect(ppPayments($user))->toBe(1);
});

it('E: a failure after the balance update rolls back and marks PROCESSING_ERROR', function () {
    ppInstallDebitTrigger();
    $user = ppUser('100000');

    $payment = ppPay($user, '30000', null, ppKey());

    expect($payment->status)->toBe(PaymentStatus::Failed);
    expect($payment->failure_code)->toBe(FailureCode::ProcessingError);
    expect(ppBalance($user))->toBe('100000.0000');
    expect(ppDebits($user))->toBe(0);
    $row = DB::table('payments')->where('user_id', $user->id)->first();
    expect($row)->not->toBeNull();
    expect($row->status)->toBe('FAILED');
    expect($row->failure_code)->toBe('PROCESSING_ERROR');
    expect($row->processed_at)->not->toBeNull();
});

it('E: the failure log carries the reference and never the key or the description', function () {
    ppInstallDebitTrigger();
    $user = ppUser('100000');
    $key = ppKey();
    $description = 'SECRET-DESCRIPTION-7731';
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged) {
        $logged[] = ['level' => $event->level, 'text' => $event->message.' '.json_encode($event->context)];
    });

    ppPay($user, '30000', $description, $key);

    $reference = DB::table('payments')->where('user_id', $user->id)->value('reference');
    expect($reference)->not->toBeNull();
    $errorsWithReference = array_filter(
        $logged,
        fn (array $entry) => in_array($entry['level'], ['error', 'critical', 'alert', 'emergency'], true)
            && str_contains($entry['text'], (string) $reference),
    );
    expect($errorsWithReference)->not->toBeEmpty();
    foreach ($logged as $entry) {
        expect(str_contains($entry['text'], $key))->toBeFalse();
        expect(str_contains($entry['text'], $description))->toBeFalse();
    }
});

it('E: when marking FAILED also fails the payment stays PENDING and the same key then completes once', function () {
    ppInstallDebitTrigger();
    ppInstallPaymentUpdateTrigger();
    $user = ppUser('100000');
    $key = ppKey();

    try {
        ppPay($user, '30000', null, $key);
    } catch (Throwable) {
    }

    $row = DB::table('payments')->where('user_id', $user->id)->first();
    expect($row)->not->toBeNull();
    expect($row->status)->toBe('PENDING');
    expect($row->failure_code)->toBeNull();
    expect(ppBalance($user))->toBe('100000.0000');
    expect(ppDebits($user))->toBe(0);

    ppDropTriggers();
    $resumed = ppPay($user, '30000', null, $key);

    expect($resumed->status)->toBe(PaymentStatus::Completed);
    expect($resumed->id)->toBe($row->id);
    expect(ppPayments($user))->toBe(1);
    expect(ppDebits($user))->toBe(1);
    expect(ppBalance($user))->toBe('70000.0000');
});

it('refuses to run inside an outer transaction and leaves no payment', function () {
    $user = ppUser('100000');

    expect(fn () => DB::transaction(fn () => ppPay($user, '30000', null, ppKey())))
        ->toThrow(LogicException::class);

    expect(ppPayments($user))->toBe(0);
    expect(ppDebits($user))->toBe(0);
    expect(ppBalance($user))->toBe('100000.0000');
});

it('keeps the payment COMPLETED when the acknowledgement is lost after the settlement commits', function () {
    $user = ppUser('100000');
    $thrown = false;
    Event::listen(TransactionCommitted::class, function () use (&$thrown, $user) {
        if ($thrown || ! DB::table('ledger_entries')->where('user_id', $user->id)->where('type', 'DEBIT')->exists()) {
            return;
        }
        $thrown = true;
        throw new RuntimeException('acknowledgement lost');
    });

    $payment = ppPay($user, '30000', null, ppKey());

    expect($thrown)->toBeTrue();
    expect($payment->status)->toBe(PaymentStatus::Completed);
    expect(ppBalance($user))->toBe('70000.0000');
    expect(ppDebits($user))->toBe(1);
    $row = DB::table('payments')->where('user_id', $user->id)->first();
    expect($row->status)->toBe('COMPLETED');
    expect($row->failure_code)->toBeNull();
});

it('gives the app role only the ledger privileges it needs', function (string $table, string $privilege, int $expected) {
    $row = DB::selectOne(
        'select case when has_table_privilege(?, ?, ?) then 1 else 0 end as ok',
        ['app_user', $table, $privilege],
    );

    expect((int) $row->ok)->toBe($expected);
})->with([
    'ledger select' => ['ledger_entries', 'SELECT', 1],
    'ledger insert' => ['ledger_entries', 'INSERT', 1],
    'ledger update' => ['ledger_entries', 'UPDATE', 0],
    'ledger delete' => ['ledger_entries', 'DELETE', 0],
    'ledger truncate' => ['ledger_entries', 'TRUNCATE', 0],
    'users delete' => ['users', 'DELETE', 0],
    'payments delete' => ['payments', 'DELETE', 0],
]);
