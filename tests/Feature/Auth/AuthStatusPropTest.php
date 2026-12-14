<?php

use App\Models\User;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;

// D-107: every authentication screen gets the session status, so a 419 that ends on it can show
// the session-expired notice inline (D-104).

it('passes the session status to the register screen', function () {
    $this->withSession(['status' => 'Notice'])
        ->get(route('register'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/Register')
            ->where('status', 'Notice'));
});

it('passes the session status to the reset password screen', function () {
    $user = User::factory()->create();

    $this->withSession(['status' => 'Notice'])
        ->get(route('password.reset', ['token' => Password::createToken($user), 'email' => $user->email]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/ResetPassword')
            ->where('status', 'Notice'));
});

it('passes the session status to the password confirmation screen', function () {
    $this->actingAs(User::factory()->create())
        ->withSession(['status' => 'Notice'])
        ->get(route('password.confirm'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/ConfirmPassword')
            ->where('status', 'Notice'));
});

it('passes the session status to the two factor challenge screen', function () {
    $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

    $user = User::factory()->withTwoFactor()->create();

    $this->withSession(['status' => 'Notice', 'login.id' => $user->id])
        ->get(route('two-factor.login'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/TwoFactorChallenge')
            ->where('status', 'Notice'));
});
