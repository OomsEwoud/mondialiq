<?php

use App\Models\User;
use Illuminate\Support\Facades\Event;
use Laravel\Fortify\Events\TwoFactorAuthenticationChallenged;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;

test('authenticated users cannot start another social login', function (string $routeName) {
    $user = User::factory()->create();
    Socialite::shouldReceive('driver')->never();

    $this->actingAs($user)
        ->get(route($routeName, ['provider' => 'google', 'code' => 'test-code']))
        ->assertRedirect();

    $this->assertAuthenticatedAs($user);
})->with(['auth.redirect', 'auth.callback']);

test('facebook callback with a provider error redirects to login', function () {
    Socialite::shouldReceive('driver')->never();

    $response = $this->get(route('auth.callback', [
        'provider' => 'facebook',
        'error' => 'access_denied',
        'error_code' => '200',
        'error_description' => 'Permissions error',
        'error_reason' => 'user_denied',
        'state' => 'test-state',
    ]));

    $response
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors([
            'socialite' => 'Facebook login was cancelled.',
        ]);

    $this->assertGuest();
});

test('socialite callback without an authorization code redirects to login', function () {
    Socialite::shouldReceive('driver')->never();

    $response = $this->get(route('auth.callback', [
        'provider' => 'facebook',
        'state' => 'test-state',
    ]));

    $response
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors([
            'socialite' => 'Social login could not be completed. Please try again.',
        ]);

    $this->assertGuest();
});

test('socialite callback signs in an existing account without two factor authentication', function (string $providerName) {
    $user = User::factory()->create(['social_provider' => $providerName, 'social_provider_id' => 'google-user-123']);
    $providerUser = (new SocialiteUser)->map([
        'id' => 'google-user-123',
        'name' => $user->name,
        'email' => $user->email,
    ]);
    $provider = Mockery::mock(Provider::class);
    $provider->shouldReceive('user')->once()->andReturn($providerUser);
    Socialite::shouldReceive('driver')->with($providerName)->once()->andReturn($provider);

    $this->withSession(['url.intended' => route('matches')])
        ->get(route('auth.callback', ['provider' => $providerName, 'code' => 'test-code']))
        ->assertRedirect(route('dashboard'))->assertSessionMissing('url.intended');

    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->social_provider_id)->toBe('google-user-123');
})->with(['google', 'facebook']);

test('new social accounts land on dashboard', function (string $providerName) {
    $providerUser = (new SocialiteUser)->setRaw(['email_verified' => true])->map([
        'id' => 'new-social-user',
        'name' => 'New User',
        'email' => 'new-user@example.com',
    ]);
    $provider = Mockery::mock(Provider::class);
    $provider->shouldReceive('user')->once()->andReturn($providerUser);
    Socialite::shouldReceive('driver')->with($providerName)->once()->andReturn($provider);

    $this->withSession(['url.intended' => route('matches')])
        ->get(route('auth.callback', ['provider' => $providerName, 'code' => 'test-code']))
        ->assertRedirect(route('dashboard'))
        ->assertSessionMissing('url.intended');

    $this->assertAuthenticatedAs(User::where('email', 'new-user@example.com')->firstOrFail());
})->with(['google', 'facebook']);

test('socialite login requires the configured second factor before authenticating', function () {
    Event::fake([TwoFactorAuthenticationChallenged::class]);
    $user = User::factory()->create();
    $user->forceFill([
        'social_provider' => 'google', 'social_provider_id' => 'google-user-123',
        'two_factor_secret' => encrypt('test-secret'),
        'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code'])),
        'two_factor_confirmed_at' => now(),
    ])->save();
    $providerUser = (new SocialiteUser)->map([
        'id' => 'google-user-123',
        'name' => $user->name,
        'email' => $user->email,
    ]);
    $provider = Mockery::mock(Provider::class);
    $provider->shouldReceive('user')->once()->andReturn($providerUser);
    Socialite::shouldReceive('driver')->with('google')->once()->andReturn($provider);

    $this->withSession(['url.intended' => route('matches')])
        ->get(route('auth.callback', ['provider' => 'google', 'code' => 'test-code']))
        ->assertRedirect(route('two-factor.login'))
        ->assertSessionHas('login.id', $user->id)
        ->assertSessionHas('login.remember', false);

    $this->assertGuest();
    Event::assertDispatched(TwoFactorAuthenticationChallenged::class);

    $this->post(route('two-factor.login.store'), ['recovery_code' => 'invalid-code'])
        ->assertSessionHasErrors('recovery_code');
    $this->assertGuest();

    $this->post(route('two-factor.login.store'), ['recovery_code' => 'recovery-code'])
        ->assertRedirect(route('dashboard'))->assertSessionMissing('url.intended');
    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->recoveryCodes())->not->toContain('recovery-code');
});

test('email alone cannot authenticate or attach a provider', function (?string $id, bool $verified) {
    $user = User::factory()->create();
    $identity = (new SocialiteUser)->setRaw(['email_verified' => $verified])->map(['id' => $id, 'email' => $user->email]);
    Socialite::shouldReceive('driver->user')->once()->andReturn($identity);
    $this->get(route('auth.callback', ['provider' => 'google', 'code' => 'test']))->assertSessionHasErrors('socialite');
    $this->assertGuest();
    expect($user->fresh()->social_provider_id)->toBeNull();
    if (! $verified || ! $id) {
        expect(session('social_link'))->toBeNull();

        return;
    }
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertSessionHasNoErrors();
    $this->post(route('confirm-social-link'), ['confirm' => 1, 'current_password' => 'wrong'])->assertSessionHasErrors('current_password');
    expect($user->fresh()->social_provider_id)->toBeNull();
    $this->post(route('confirm-social-link'), ['confirm' => 1, 'current_password' => 'password'])->assertSessionHasNoErrors();
    expect($user->fresh()->social_provider_id)->toBe($id);
})->with([[null, true], ['subject', false], ['subject', true]]);
