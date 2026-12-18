<?php

use App\Enums\CategoryKind;
use App\Enums\TeamRole;
use App\Enums\TransactionType;
use App\Models\Account;
use App\Models\Team;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;

// Spec 001, R10 (D-104, D-107): a 419 shows no error page. It redirects with the session-expired
// notice: inline (status) when it ends on an authentication screen, as a toast when it ends on an
// app screen. The tests run as production, so the CSRF check is on, and send a stale token.

const SESSION_EXPIRED = 'Su sesión ha expirado. Inténtelo de nuevo.';

beforeEach(function () {
    $this->withoutVite();
    useProductionErrorPages();

    $this->team = Team::factory()->create();
    $this->owner = teamUser($this->team, TeamRole::Owner);
    $this->owner->forceFill(['current_team_id' => $this->team->id])->save();
    $this->account = Account::factory()->create(['team_id' => $this->team->id, 'initial_balance' => '1000.00']);

    $this->transactionPayload = [
        '_token' => 'stale',
        'account_id' => $this->account->id,
        'category_id' => makeCategory($this->team, CategoryKind::Expense)->id,
        'type' => TransactionType::Expense->value,
        'amount' => '50.00',
        'date' => '2026-09-15',
    ];
});

it('sends a guest back to the login with the notice inline', function () {
    $response = $this->from(route('login'))
        ->post(route('login.store'), ['_token' => 'stale', 'email' => 'a@example.com', 'password' => 'secret']);

    $response->assertStatus(303)
        ->assertRedirect(route('login'))
        ->assertSessionHas('status', SESSION_EXPIRED);

    $this->get(route('login'))->assertInertia(fn (Assert $page) => $page
        ->component('auth/Login')
        ->where('status', SESSION_EXPIRED));

    $this->assertGuest();
});

it('sends a signed-in user back to the app screen with the toast', function () {
    $response = $this->actingAs($this->owner)
        ->from(route('dashboard', $this->team))
        ->post(route('transactions.store', $this->team), $this->transactionPayload);

    $response->assertStatus(303)
        ->assertRedirect(route('dashboard', $this->team))
        ->assertInertiaFlash('toast', ['type' => 'warning', 'message' => SESSION_EXPIRED]);

    expect(Transaction::where('team_id', $this->team->id)->count())->toBe(0)
        ->and($this->account->fresh()->current_balance)->toBe('1000.00');
});

it('sends a signed-in user without a previous page to their home with the toast', function () {
    $response = $this->actingAs($this->owner)
        ->post(route('transactions.store', $this->team), $this->transactionPayload);

    $response->assertStatus(303)
        ->assertRedirect(route('dashboard', $this->owner->homeTeam()))
        ->assertInertiaFlash('toast', ['type' => 'warning', 'message' => SESSION_EXPIRED]);

    expect(Transaction::where('team_id', $this->team->id)->count())->toBe(0)
        ->and($this->account->fresh()->current_balance)->toBe('1000.00');
});

it('sends a guest coming from an app screen straight to the login', function () {
    // The session expired, so "back" would bounce to the login and lose the notice on the way.
    $response = $this->from(route('dashboard', $this->team))
        ->post(route('transactions.store', $this->team), $this->transactionPayload);

    $response->assertStatus(303)
        ->assertRedirect(route('login'))
        ->assertSessionHas('status', SESSION_EXPIRED);

    expect(Transaction::where('team_id', $this->team->id)->count())->toBe(0)
        ->and($this->account->fresh()->current_balance)->toBe('1000.00');
});

it('never redirects to another host', function () {
    $response = $this->withHeader('Referer', 'https://evil.example/login')
        ->post(route('login.store'), ['_token' => 'stale', 'email' => 'a@example.com', 'password' => 'secret']);

    $response->assertStatus(303)
        ->assertRedirect(route('login'))
        ->assertSessionHas('status', SESSION_EXPIRED);
});

it('keeps the JSON 419 for a client that asked for JSON', function () {
    $this->postJson(route('login.store'), ['_token' => 'stale'])
        ->assertStatus(419)
        ->assertJsonStructure(['message']);
});

it('sends a guest back to the register form with the notice inline', function () {
    $response = $this->from(route('register'))->post(route('register.store'), [
        '_token' => 'stale',
        'name' => 'New user',
        'email' => 'new@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $response->assertStatus(303)
        ->assertRedirect(route('register'))
        ->assertSessionHas('status', SESSION_EXPIRED);

    $this->get(route('register'))->assertInertia(fn (Assert $page) => $page
        ->component('auth/Register')
        ->where('status', SESSION_EXPIRED));

    expect(User::where('email', 'new@example.com')->exists())->toBeFalse();
});

it('sends a guest back to the reset form, whose token is still valid, with the notice inline', function () {
    $user = User::factory()->create(['email' => 'reset@example.com']);
    $token = Password::createToken($user);
    $resetUrl = route('password.reset', ['token' => $token, 'email' => $user->email]);

    $response = $this->from($resetUrl)->post(route('password.update'), [
        '_token' => 'stale',
        'token' => $token,
        'email' => $user->email,
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ]);

    $response->assertStatus(303)
        ->assertRedirect($resetUrl)
        ->assertSessionHas('status', SESSION_EXPIRED);

    $this->get($resetUrl)->assertInertia(fn (Assert $page) => $page
        ->component('auth/ResetPassword')
        ->where('status', SESSION_EXPIRED));

    expect(Hash::check('password', $user->fresh()->password))->toBeTrue()
        ->and(DB::table('password_reset_tokens')->where('email', $user->email)->exists())->toBeTrue();
});

it('sends an unverified user back to the email verification screen with the notice inline', function () {
    $user = User::factory()->unverified()->create();

    $response = $this->actingAs($user)
        ->from(route('verification.notice'))
        ->post(route('verification.send'), ['_token' => 'stale']);

    $response->assertStatus(303)
        ->assertRedirect(route('verification.notice'))
        ->assertSessionHas('status', SESSION_EXPIRED);
});

it('sends a guest back to the two factor challenge while the session still holds login.id', function () {
    $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

    $user = User::factory()->withTwoFactor()->create();

    $response = $this->withSession(['login.id' => $user->id])
        ->from(route('two-factor.login'))
        ->post(route('two-factor.login.store'), ['_token' => 'stale', 'code' => '123456']);

    $response->assertStatus(303)
        ->assertRedirect(route('two-factor.login'))
        ->assertSessionHas('status', SESSION_EXPIRED);

    $this->assertGuest();
});

it('sends a guest from the two factor challenge to the login once login.id is gone', function () {
    $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

    $response = $this->from(route('two-factor.login'))
        ->post(route('two-factor.login.store'), ['_token' => 'stale', 'code' => '123456']);

    $response->assertStatus(303)
        ->assertRedirect(route('login'))
        ->assertSessionHas('status', SESSION_EXPIRED);
});

it('sends a signed-in user back to the password confirmation with the notice inline', function () {
    $response = $this->actingAs($this->owner)
        ->from(route('password.confirm'))
        ->post(route('password.confirm.store'), ['_token' => 'stale', 'password' => 'password']);

    $response->assertStatus(303)
        ->assertRedirect(route('password.confirm'))
        ->assertSessionHas('status', SESSION_EXPIRED);
});
