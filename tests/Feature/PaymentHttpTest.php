<?php

use App\Actions\OpenAccount;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PaymentController;
use App\Http\Requests\StorePaymentRequest;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

covers(PaymentController::class, DashboardController::class, StorePaymentRequest::class, DatabaseSeeder::class);

beforeEach(function (): void {
    $this->withoutVite();
    config(['inertia.testing.ensure_pages_exist' => false]);
});

function httpOpen(string $balance = '100000'): User
{
    return app(OpenAccount::class)->handle('Awa', Str::lower(Str::random(12)).'@example.test', 'demo-password-only', $balance);
}

/** @return array{receiver_phone: string, receiver_name: string} */
function httpReceiver(): array
{
    return ['receiver_phone' => '690000001', 'receiver_name' => 'Brice Talla'];
}

function httpBalance(User $user): string
{
    return (string) DB::table('users')->where('id', $user->id)->value('balance');
}

function httpPay(User $user, string $amount, ?string $key = null, array $extra = []): string
{
    test()->actingAs($user)->post('/payments', array_merge(httpReceiver(), [
        'amount' => $amount,
        'idempotency_key' => $key ?? Str::uuid()->toString(),
    ], $extra));

    return (string) DB::table('payments')->where('user_id', $user->id)->orderByDesc('id')->value('reference');
}

function httpPaymentCount(?User $user = null): int
{
    $query = DB::table('payments');

    return $user ? $query->where('user_id', $user->id)->count() : $query->count();
}

test('payment pays from the authenticated user even when user_id is sent', function (): void {
    $awa = httpOpen();
    $brice = httpOpen('20000');

    $reference = httpPay($awa, '30000', null, ['user_id' => $brice->id]);

    $row = DB::table('payments')->where('reference', $reference)->first();
    expect((int) $row->user_id)->toBe($awa->id)
        ->and($row->status)->toBe('COMPLETED')
        ->and(httpBalance($awa))->toBe('70000.0000')
        ->and(httpBalance($brice))->toBe('20000.0000')
        ->and(httpPaymentCount($brice))->toBe(0);
});

test('a successful payment redirects to the payment page that shows the ledger balances', function (): void {
    $awa = httpOpen();
    $key = Str::uuid()->toString();

    $response = $this->actingAs($awa)->post('/payments', [...httpReceiver(), 'amount' => '30000', 'idempotency_key' => $key]);
    $reference = (string) DB::table('payments')->where('user_id', $awa->id)->value('reference');

    $response->assertRedirect(route('payments.show', $reference));
    $this->get(route('payments.show', $reference))->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page
            ->where('payment.reference', $reference)
            ->where('payment.amount', '30000.0000')
            ->where('payment.status', 'COMPLETED')
            ->where('payment.balanceBefore', '100000.0000')
            ->where('payment.balanceAfter', '70000.0000')
            ->where('payment.idempotencyKey', $key)
    );
});

test('same key with a different amount returns to the form with an idempotency_key error and no extra debit', function (): void {
    $awa = httpOpen();
    $key = Str::uuid()->toString();
    httpPay($awa, '30000', $key);

    $this->from('/')->actingAs($awa)->post('/payments', [...httpReceiver(), 'amount' => '40000', 'idempotency_key' => $key])
        ->assertRedirect('/')
        ->assertSessionHasErrors('idempotency_key');

    expect(httpBalance($awa))->toBe('70000.0000')
        ->and(httpPaymentCount($awa))->toBe(1);
});

test('replaying the same key and amount over HTTP debits once', function (): void {
    $awa = httpOpen();
    $key = Str::uuid()->toString();

    $first = httpPay($awa, '30000', $key);
    $second = httpPay($awa, '30000', $key);

    expect($second)->toBe($first)
        ->and(httpBalance($awa))->toBe('70000.0000')
        ->and(httpPaymentCount($awa))->toBe(1)
        ->and(DB::table('ledger_entries')->where('type', 'DEBIT')->count())->toBe(1);
});

test('the same key with 7,80 after 7.8 is the same request and not a conflict', function (): void {
    $awa = httpOpen();
    $key = Str::uuid()->toString();
    httpPay($awa, '7.8', $key);

    $this->from('/')->actingAs($awa)->post('/payments', [...httpReceiver(), 'amount' => '7,80', 'idempotency_key' => $key])
        ->assertSessionHasNoErrors();

    expect(httpBalance($awa))->toBe('99992.2000')
        ->and(httpPaymentCount($awa))->toBe(1);
});

test('an empty description and an absent one are the same request', function (): void {
    $awa = httpOpen();
    $key = Str::uuid()->toString();
    httpPay($awa, '10', $key);

    $this->from('/')->actingAs($awa)->post('/payments', [...httpReceiver(), 'amount' => '10', 'description' => '', 'idempotency_key' => $key])
        ->assertSessionHasNoErrors();

    expect(httpBalance($awa))->toBe('99990.0000')
        ->and(httpPaymentCount($awa))->toBe(1);
});

test('invalid amounts are validation errors with no payment and no balance change', function (string $amount): void {
    $awa = httpOpen();

    $this->from('/')->actingAs($awa)->post('/payments', [...httpReceiver(), 'amount' => $amount, 'idempotency_key' => Str::uuid()->toString()])
        ->assertRedirect('/')
        ->assertSessionHasErrors('amount');

    expect(httpPaymentCount())->toBe(0)
        ->and(httpBalance($awa))->toBe('100000.0000');
})->with(['1e5', '-1', '0', '0.0000', '1.00001', '1234567890123456', 'abc', '', '1 000', '1.']);

test('JSON number and array amounts are 422 with no payment', function (mixed $amount): void {
    $awa = httpOpen();

    $this->actingAs($awa)->postJson('/payments', [...httpReceiver(), 'amount' => $amount, 'idempotency_key' => Str::uuid()->toString()])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('amount');

    expect(httpPaymentCount())->toBe(0)
        ->and(httpBalance($awa))->toBe('100000.0000');
})->with([[100], [1.5], [['1']], [['amount' => '1']]]);

test('an array amount in a form post is a validation error', function (): void {
    $awa = httpOpen();

    $this->from('/')->actingAs($awa)->post('/payments', [...httpReceiver(), 'amount' => ['5'], 'idempotency_key' => Str::uuid()->toString()])
        ->assertSessionHasErrors('amount');

    expect(httpPaymentCount())->toBe(0);
});

test('a non-uuid or missing idempotency key is a validation error with no payment', function (?string $key): void {
    $awa = httpOpen();
    $payload = [...httpReceiver(), 'amount' => '10'];
    if ($key !== null) {
        $payload['idempotency_key'] = $key;
    }

    $this->from('/')->actingAs($awa)->post('/payments', $payload)
        ->assertRedirect('/')
        ->assertSessionHasErrors('idempotency_key');

    expect(httpPaymentCount())->toBe(0)
        ->and(httpBalance($awa))->toBe('100000.0000');
})->with(['not-a-uuid', '12345', '', null]);

test('boundary valid amounts are accepted and settle exactly', function (string $amount, string $expectedBalance): void {
    $awa = httpOpen();

    $this->actingAs($awa)->post('/payments', [...httpReceiver(), 'amount' => $amount, 'idempotency_key' => Str::uuid()->toString()])
        ->assertSessionHasNoErrors();

    expect(httpBalance($awa))->toBe($expectedBalance)
        ->and(httpPaymentCount($awa))->toBe(1);
})->with([
    'comma decimal' => ['7,80', '99992.2000'],
    'padded' => [' 7,8 ', '99992.2000'],
    'four decimals' => ['19.4425', '99980.5575'],
    'smallest' => ['0.0001', '99999.9999'],
]);

test('an amount above the balance is an error message with no payment', function (string $amount): void {
    $awa = httpOpen();
    $key = Str::uuid()->toString();

    $this->from('/')->actingAs($awa)->post('/payments', [...httpReceiver(), 'amount' => $amount, 'idempotency_key' => $key])
        ->assertRedirect('/')
        ->assertSessionHasErrors(['amount' => "Le solde est insuffisant. Aucun paiement n'a été créé."]);

    expect(httpPaymentCount($awa))->toBe(0)
        ->and(httpBalance($awa))->toBe('100000.0000');
})->with(['100000.0001', '100001', '999999999999999']);

test('the whole balance can be paid and then replayed once it is empty', function (): void {
    $awa = httpOpen();
    $key = Str::uuid()->toString();
    $reference = httpPay($awa, '100000', $key);

    $this->actingAs($awa)->post('/payments', [...httpReceiver(), 'amount' => '100000', 'idempotency_key' => $key])
        ->assertRedirect(route('payments.show', $reference));

    expect(httpPaymentCount($awa))->toBe(1)
        ->and(httpBalance($awa))->toBe('0.0000');
});

test('description of 140 characters is accepted and 141 is rejected', function (): void {
    $awa = httpOpen();

    $this->from('/')->actingAs($awa)->post('/payments', [...httpReceiver(), 'amount' => '1', 'description' => str_repeat('a', 141), 'idempotency_key' => Str::uuid()->toString()])
        ->assertSessionHasErrors('description');
    expect(httpPaymentCount())->toBe(0);

    $this->actingAs($awa)->post('/payments', [...httpReceiver(), 'amount' => '1', 'description' => str_repeat('a', 140), 'idempotency_key' => Str::uuid()->toString()])
        ->assertSessionHasNoErrors();
    expect(httpPaymentCount($awa))->toBe(1);
});

test('another user reference and an unknown reference give the same 404', function (): void {
    $awa = httpOpen();
    $brice = httpOpen('20000');
    $reference = httpPay($awa, '10');

    $foreign = $this->actingAs($brice)->get('/payments/'.$reference);
    $unknown = $this->actingAs($brice)->get('/payments/PAY-01ARZ3NDEKTSV4RRFFQ69G5FAV');

    $foreign->assertNotFound();
    $unknown->assertNotFound();
    expect($foreign->getContent())->toBe($unknown->getContent());
});

test('search finds a reference typed in lowercase with spaces and refuses another user reference', function (): void {
    $awa = httpOpen();
    $brice = httpOpen('20000');
    $reference = httpPay($awa, '10');

    $this->actingAs($awa)->get('/payments/search?reference='.urlencode('  '.strtolower($reference).'  '))
        ->assertRedirect(route('payments.show', $reference));

    $this->from('/')->actingAs($brice)->get('/payments/search?reference='.urlencode($reference))
        ->assertRedirect('/');
    $this->get('/')->assertInertia(
        fn (AssertableInertia $page) => $page->where('flash.error', fn ($message) => is_string($message) && $message !== '')
    );
});

test('search for an unknown reference goes back with a message', function (): void {
    $awa = httpOpen();

    $this->from('/')->actingAs($awa)->get('/payments/search?reference=PAY-UNKNOWN')
        ->assertRedirect('/');
    $this->get('/')->assertInertia(
        fn (AssertableInertia $page) => $page->where('flash.error', fn ($message) => is_string($message) && $message !== '')
    );
});

test('history shows only own payments, newest first, 15 per page', function (): void {
    $awa = httpOpen();
    $brice = httpOpen('20000');
    $references = [];
    foreach (range(1, 16) as $i) {
        $references[] = httpPay($awa, '1');
    }
    $foreign = httpPay($brice, '1');
    $newestFirst = array_reverse($references);

    $this->actingAs($awa)->get('/')->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page
            ->where('balance', '99984.0000')
            ->has('payments.data', 15)
            ->where('payments.currentPage', 1)
            ->where('payments.lastPage', 2)
            ->where('payments.data.0.reference', $newestFirst[0])
            ->where('payments.data.14.reference', $newestFirst[14])
    );

    $this->actingAs($awa)->get('/?page=2')->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page
            ->has('payments.data', 1)
            ->where('payments.data.0.reference', $newestFirst[15])
            ->where('payments.currentPage', 2)
    );

    expect($foreign)->not->toBeIn($references);
});

test('history page beyond the last or non numeric does not error', function (string $page): void {
    $awa = httpOpen();
    httpPay($awa, '1');

    $this->actingAs($awa)->get('/?page='.$page)->assertOk();
})->with(['99', 'abc', '0', '-1', '9999999999999999999']);

test('seeder run twice keeps a spent balance and creates three users with three opening rows', function (): void {
    $seed = fn () => app()->call([app()->make(DatabaseSeeder::class), 'run']);

    $seed();
    $awa = User::where('email', 'awa@example.test')->firstOrFail();
    $reference = httpPay($awa, '30000');
    $seed();

    expect($reference)->not->toBe('')
        ->and(httpBalance($awa))->toBe('70000.0000')
        ->and(DB::table('users')->count())->toBe(3)
        ->and(DB::table('ledger_entries')->where('type', 'OPENING')->count())->toBe(3)
        ->and(DB::table('users')->where('email', 'brice@example.test')->value('balance'))->toBe('20000.0000')
        ->and(DB::table('users')->where('email', 'carine@example.test')->value('balance'))->toBe('1000.5000');
});

test('seeding in production throws and creates no user', function (): void {
    app()->detectEnvironment(fn () => 'production');

    try {
        expect(fn () => app()->call([app()->make(DatabaseSeeder::class), 'run']))->toThrow(RuntimeException::class);
    } finally {
        app()->detectEnvironment(fn () => 'testing');
    }

    expect(DB::table('users')->count())->toBe(0);
});

test('a description with NUL or invalid UTF-8 is a validation error with no payment', function (string $description): void {
    $awa = httpOpen();

    $this->from('/')->actingAs($awa)->post('/payments', [...httpReceiver(), 'amount' => '10', 'description' => $description, 'idempotency_key' => Str::uuid()->toString()])
        ->assertRedirect('/')
        ->assertSessionHasErrors('description');

    expect(httpPaymentCount())->toBe(0)
        ->and(httpBalance($awa))->toBe('100000.0000');
})->with([
    'nul' => ["ab\0cd"],
    'invalid utf8' => ["\xFF"],
]);

test('an amount or idempotency key of invalid UTF-8 is a validation error on its own field', function (string $field): void {
    $awa = httpOpen();
    $payload = [...httpReceiver(), 'amount' => '10', 'idempotency_key' => Str::uuid()->toString()];
    $payload[$field] = "\xFF";

    $this->from('/')->actingAs($awa)->post('/payments', $payload)
        ->assertRedirect('/')
        ->assertSessionHasErrors($field);

    expect(httpPaymentCount())->toBe(0)
        ->and(httpBalance($awa))->toBe('100000.0000');
})->with(['amount', 'idempotency_key']);

test('searching a malformed reference goes back with a message instead of erroring', function (string $query): void {
    $awa = httpOpen();

    $this->from('/')->actingAs($awa)->get('/payments/search?reference='.$query)
        ->assertRedirect('/');
    $this->get('/')->assertInertia(
        fn (AssertableInertia $page) => $page->where('flash.error', fn ($message) => is_string($message) && $message !== '')
    );
})->with(['invalid utf8' => ['%FF'], 'nul' => ['PAY%00X']]);

test('a malformed reference is refused before the database', function (string $segment, int $status): void {
    $awa = httpOpen();

    $this->actingAs($awa)->get('/payments/'.$segment)->assertStatus($status);
})->with([
    'invalid utf8' => [rawurlencode("\xFF"), 400],
    'nul' => [rawurlencode("PAY-\0X"), 404],
]);

test('a failing payment insert returns 500 and the logs never contain the key or the description', function (): void {
    $awa = httpOpen();
    $key = Str::uuid()->toString();
    $description = 'SECRET-DESCRIPTION-7731';
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged): void {
        $text = $event->message.' '.json_encode($event->context, JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        $exception = $event->context['exception'] ?? null;
        if ($exception instanceof Throwable) {
            $text .= ' '.$exception->getMessage();
        }
        $logged[] = ['level' => $event->level, 'text' => $text];
    });

    DB::unprepared('CREATE FUNCTION http_fail_payment_insert() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN RAISE EXCEPTION \'forced payment insert failure\'; END; $$');
    DB::unprepared('CREATE TRIGGER http_fail_payment_insert BEFORE INSERT ON payments FOR EACH ROW EXECUTE FUNCTION http_fail_payment_insert()');

    try {
        $this->actingAs($awa)->post('/payments', [...httpReceiver(), 'amount' => '30000', 'description' => $description, 'idempotency_key' => $key])
            ->assertStatus(500);
    } finally {
        DB::unprepared('DROP TRIGGER IF EXISTS http_fail_payment_insert ON payments');
        DB::unprepared('DROP FUNCTION IF EXISTS http_fail_payment_insert()');
    }

    $errors = array_filter($logged, fn (array $entry) => in_array($entry['level'], ['error', 'critical', 'alert', 'emergency'], true));
    expect($errors)->not->toBeEmpty();
    foreach ($logged as $entry) {
        expect(str_contains($entry['text'], $key))->toBeFalse();
        expect(str_contains($entry['text'], $description))->toBeFalse();
    }
    expect(httpPaymentCount())->toBe(0)
        ->and(httpBalance($awa))->toBe('100000.0000');
});

test('the receiver is stored with the payment and shown with it', function (): void {
    $awa = httpOpen();
    $brice = httpOpen('20000');

    $reference = httpPay($awa, '30000', null, ['receiver_phone' => '0690000001', 'receiver_name' => 'Brice Talla']);

    $row = DB::table('payments')->where('reference', $reference)->first();
    expect($row->receiver_phone)->toBe('0690000001')
        ->and($row->receiver_name)->toBe('Brice Talla')
        ->and(httpBalance($awa))->toBe('70000.0000')
        ->and(httpBalance($brice))->toBe('20000.0000');
    $this->actingAs($awa)->get('/payments/'.$reference)->assertInertia(
        fn (AssertableInertia $page) => $page
            ->where('payment.receiverPhone', '0690000001')
            ->where('payment.receiverName', 'Brice Talla')
            ->etc()
    );
});

test('an invalid receiver is a validation error with no payment', function (string $field, mixed $value): void {
    $awa = httpOpen();
    $payload = [...httpReceiver(), 'amount' => '10', 'idempotency_key' => Str::uuid()->toString()];
    $payload[$field] = $value;

    $this->from('/')->actingAs($awa)->post('/payments', $payload)
        ->assertRedirect('/')
        ->assertSessionHasErrors($field);

    expect(httpPaymentCount())->toBe(0)
        ->and(httpBalance($awa))->toBe('100000.0000');
})->with([
    'phone missing' => ['receiver_phone', null],
    'phone 7 digits' => ['receiver_phone', '6900000'],
    'phone 16 digits' => ['receiver_phone', '6900000010000000'],
    'phone with letters' => ['receiver_phone', '69000000a'],
    'phone negative' => ['receiver_phone', '-690000001'],
    'phone decimal' => ['receiver_phone', '690000.001'],
    'phone exponent' => ['receiver_phone', '69e0000001'],
    'phone array' => ['receiver_phone', ['690000001']],
    'phone invalid utf8' => ['receiver_phone', "\xFF"],
    'name missing' => ['receiver_name', null],
    'name blank' => ['receiver_name', '   '],
    'name 121 characters' => ['receiver_name', str_repeat('a', 121)],
    'name array' => ['receiver_name', ['Brice']],
    'name nul' => ['receiver_name', "Bri\0ce"],
    'name invalid utf8' => ['receiver_name', "\xFF"],
]);

test('boundary valid receivers are accepted', function (string $phone, string $name): void {
    $awa = httpOpen();

    $reference = httpPay($awa, '10', null, ['receiver_phone' => $phone, 'receiver_name' => $name]);

    $row = DB::table('payments')->where('reference', $reference)->first();
    expect($row->receiver_phone)->toBe($phone)
        ->and($row->receiver_name)->toBe($name)
        ->and($row->status)->toBe('COMPLETED');
})->with([
    '8 digits and 1 character' => ['69000000', 'B'],
    '15 digits and 120 accented characters' => ['237690000001234', str_repeat('é', 120)],
]);

test('the same key for another receiver is refused without a second debit', function (string $field, string $value): void {
    $awa = httpOpen();
    $key = Str::uuid()->toString();
    httpPay($awa, '30000', $key);

    $this->from('/')->actingAs($awa)->post('/payments', [...httpReceiver(), 'amount' => '30000', 'idempotency_key' => $key, $field => $value])
        ->assertRedirect('/')
        ->assertSessionHasErrors('idempotency_key');

    expect(httpPaymentCount($awa))->toBe(1)
        ->and(httpBalance($awa))->toBe('70000.0000');
})->with([
    'phone' => ['receiver_phone', '690000002'],
    'name' => ['receiver_name', 'Carine Mbarga'],
]);

test('the dashboard counts only the payments of the authenticated user', function (): void {
    $awa = httpOpen();
    $brice = httpOpen('20000');
    httpPay($awa, '10');
    httpPay($awa, '20');
    $failed = httpPay($awa, '30');
    DB::table('payments')->where('reference', $failed)->update(['status' => 'FAILED', 'failure_code' => 'PROCESSING_ERROR']);
    httpPay($brice, '5');

    $this->actingAs($awa)->get('/')->assertInertia(
        fn (AssertableInertia $page) => $page
            ->where('stats.completed', 2)
            ->where('stats.failed', 1)
            ->where('payments.total', 3)
            ->where('payments.from', 1)
            ->where('payments.to', 3)
            ->etc()
    );
});
