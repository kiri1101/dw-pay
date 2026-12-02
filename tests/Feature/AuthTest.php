<?php

use App\Actions\OpenAccount;
use App\Http\Controllers\LoginController;
use App\Http\Requests\LoginRequest;
use App\Models\User;
use Illuminate\Support\Str;

covers(LoginController::class, LoginRequest::class);

beforeEach(function (): void {
    $this->withoutVite();
    config(['inertia.testing.ensure_pages_exist' => false]);
});

function authOpen(string $balance = '100000'): User
{
    return app(OpenAccount::class)->handle('Awa', Str::lower(Str::random(12)).'@example.test', 'demo-password-only', $balance);
}

test('guest is redirected to login from every protected route', function (string $method, string $uri): void {
    $this->{$method}($uri)->assertRedirect(route('login'));
})->with([
    ['get', '/'],
    ['get', '/payments/search?reference=PAY-X'],
    ['post', '/payments'],
    ['get', '/payments/PAY-X'],
    ['post', '/logout'],
]);

test('login with valid credentials authenticates and regenerates the session id', function (): void {
    $user = authOpen();
    $this->withSession([]);
    $before = session()->getId();

    $this->post('/login', ['email' => $user->email, 'password' => 'demo-password-only'])
        ->assertRedirect();

    $this->assertAuthenticatedAs($user);
    expect(session()->getId())->not->toBe($before);
});

test('wrong password and unknown email give the same single generic error and stay guest', function (): void {
    $user = authOpen();

    $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password'])->assertSessionHasErrors('email');
    $wrongPassword = session('errors')->first('email');

    $this->post('/login', ['email' => 'nobody-'.Str::random(8).'@example.test', 'password' => 'wrong-password'])->assertSessionHasErrors('email');
    $unknownEmail = session('errors')->first('email');

    expect($wrongPassword)->toBe('Identifiants incorrects.')
        ->and($unknownEmail)->toBe($wrongPassword);
    $this->assertGuest();
});

test('the sixth login attempt in a minute is refused even with the correct password', function (): void {
    $user = authOpen();

    foreach (range(1, 5) as $attempt) {
        $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password']);
        $this->assertGuest();
    }

    $this->post('/login', ['email' => $user->email, 'password' => 'demo-password-only']);

    $this->assertGuest();
});

test('the fifth attempt is still allowed and another email is not throttled', function (): void {
    $victim = authOpen();
    $other = authOpen();

    foreach (range(1, 4) as $attempt) {
        $this->post('/login', ['email' => $victim->email, 'password' => 'wrong-password']);
    }
    $this->post('/login', ['email' => $victim->email, 'password' => 'demo-password-only']);
    $this->assertAuthenticatedAs($victim);

    $this->post('/logout');

    foreach (range(1, 5) as $attempt) {
        $this->post('/login', ['email' => $victim->email, 'password' => 'wrong-password']);
    }

    $this->post('/login', ['email' => $other->email, 'password' => 'demo-password-only']);
    $this->assertAuthenticatedAs($other);
});

test('logout leaves the user a guest and invalidates the session', function (): void {
    $user = authOpen();
    $this->actingAs($user)->withSession(['marker' => 'kept']);
    $before = session()->getId();

    $this->post('/logout')->assertRedirect();

    $this->assertGuest();
    expect(session()->getId())->not->toBe($before)
        ->and(session()->has('marker'))->toBeFalse();
    $this->get('/')->assertRedirect(route('login'));
});

test('an authenticated user is kept away from the login page', function (): void {
    $this->actingAs(authOpen())->get('/login')->assertRedirect();
});

test('an email with a NUL or invalid UTF-8 suffix is a validation error even with the correct password', function (string $suffix): void {
    $user = authOpen();

    $this->post('/login', ['email' => $user->email.$suffix, 'password' => 'demo-password-only'])
        ->assertSessionHasErrors('email');

    $this->assertGuest();
})->with([
    'nul suffix' => ["\0anything"],
    'invalid utf8 suffix' => ["\xFF"],
]);

test('array email and password are validation errors and stay guest', function (): void {
    authOpen();

    $this->post('/login', ['email' => ['a@x.test'], 'password' => ['demo-password-only']])
        ->assertSessionHasErrors(['email', 'password']);

    $this->assertGuest();
});

test('case variants of one email share the throttle and the limit expires after 61 seconds', function (): void {
    $user = authOpen();
    $variants = [
        strtoupper($user->email),
        ucfirst($user->email),
        substr_replace($user->email, strtoupper($user->email[1]), 1, 1),
        substr_replace($user->email, strtoupper($user->email[2]), 2, 1),
        substr_replace($user->email, strtoupper($user->email[3]), 3, 1),
    ];

    foreach ($variants as $variant) {
        $this->post('/login', ['email' => $variant, 'password' => 'wrong-password']);
        $this->assertGuest();
    }

    $this->post('/login', ['email' => $user->email, 'password' => 'demo-password-only']);
    $this->assertGuest();

    $this->travel(61)->seconds();

    $this->post('/login', ['email' => $user->email, 'password' => 'demo-password-only']);
    $this->assertAuthenticatedAs($user);
});

test('an upper case email with the correct password logs in', function (): void {
    $user = authOpen();

    $this->post('/login', ['email' => strtoupper($user->email), 'password' => 'demo-password-only'])
        ->assertRedirect();

    $this->assertAuthenticatedAs($user);
});
