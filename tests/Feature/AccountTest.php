<?php

use App\Actions\OpenAccount;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

covers(OpenAccount::class);

afterEach(function () {
    DB::unprepared('DROP TRIGGER IF EXISTS acct_fail_ledger ON ledger_entries');
    DB::unprepared('DROP FUNCTION IF EXISTS acct_fail_ledger()');
});

function acctEmail(): string
{
    return Str::lower(Str::random(12)).'@example.test';
}

it('opens an account with its balance and one OPENING ledger row', function (string $opening, string $stored) {
    $email = acctEmail();

    $user = app(OpenAccount::class)->handle('Awa', $email, 'demo-password-only', $opening);

    expect($user->email)->toBe($email);
    $row = DB::table('users')->where('email', $email)->first();
    expect($row)->not->toBeNull();
    expect($row->balance)->toBe($stored);
    expect($user->id)->toBe($row->id);

    $entries = DB::table('ledger_entries')->where('user_id', $row->id)->get();
    expect($entries)->toHaveCount(1);
    expect($entries[0]->type)->toBe('OPENING');
    expect($entries[0]->payment_id)->toBeNull();
    expect($entries[0]->amount)->toBe($stored);
    expect($entries[0]->balance_before)->toBe('0.0000');
    expect($entries[0]->balance_after)->toBe($stored);
})->with([
    'whole' => ['100000', '100000.0000'],
    'decimal' => ['1000.5', '1000.5000'],
]);

it('stores the password hashed', function () {
    $email = acctEmail();

    app(OpenAccount::class)->handle('Awa', $email, 'demo-password-only', '100000');

    $stored = DB::table('users')->where('email', $email)->value('password');
    expect($stored)->not->toBe('demo-password-only');
    expect(Hash::check('demo-password-only', (string) $stored))->toBeTrue();
});

it('leaves no user when the ledger insert fails', function () {
    DB::unprepared(
        'CREATE FUNCTION acct_fail_ledger() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN RAISE EXCEPTION \'forced ledger failure\'; END; $$'
    );
    DB::unprepared(
        'CREATE TRIGGER acct_fail_ledger BEFORE INSERT ON ledger_entries FOR EACH ROW EXECUTE FUNCTION acct_fail_ledger()'
    );
    $email = acctEmail();

    $thrown = false;
    try {
        app(OpenAccount::class)->handle('Awa', $email, 'demo-password-only', '100000');
    } catch (Throwable) {
        $thrown = true;
    }

    expect($thrown)->toBeTrue();
    expect(User::query()->where('email', $email)->count())->toBe(0);
    expect(DB::table('ledger_entries')->count())->toBe(0);
});

it('stores the email trimmed and in lower case, as login reads it', function () {
    $user = app(OpenAccount::class)->handle('Awa', ' Awa.Case@Example.test ', 'demo-password-only', '100');

    expect(DB::table('users')->where('id', $user->id)->value('email'))->toBe('awa.case@example.test');
});
