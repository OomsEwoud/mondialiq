<?php

use App\Models\Scoreboard;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

test('profile page is displayed', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->get(route('edit-account'));

    $response->assertOk();
});

test('profile page receives account specific user fields', function () {
    $user = User::factory()->create([
        'password' => null,
        'social_provider' => 'google',
    ]);

    $response = $this
        ->actingAs($user)
        ->get(route('edit-account'));

    $accountUser = $response->inertiaProps('accountUser');

    expect($accountUser)->toMatchArray([
        'id' => $user->id,
        'name' => $user->name,
        'email' => $user->email,
        'social_provider' => 'google',
        'has_password' => false,
        'is_sso_only' => true,
    ])->toHaveKey('email_verified_at');
});

test('profile information can be updated', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch(route('update-account'), [
            'name' => 'Test User',
            'email' => 'test@example.com', 'current_password' => 'password',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('edit-account'));

    $user->refresh();

    expect($user->name)->toBe('Test User');
    expect($user->email)->toBe('test@example.com');
    expect($user->email_verified_at)->toBeNull();
});

test('email verification status is unchanged when the email address is unchanged', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch(route('update-account'), [
            'name' => 'Test User',
            'email' => $user->email,
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('edit-account'));

    expect($user->refresh()->email_verified_at)->not->toBeNull();
});

test('profile avatar can be updated', function () {
    Storage::fake('public');

    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch(route('update-account'), [
            'name' => $user->name,
            'email' => $user->email,
            'avatar' => UploadedFile::fake()->image('avatar.jpg'),
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('edit-account'));

    $user->refresh();

    expect($user->avatar)->toStartWith('avatars/');
    expect($user->avatar_type)->toBe('upload');

    Storage::disk('public')->assertExists($user->avatar);
});

test('sso only user can update name and avatar without changing email', function () {
    Storage::fake('public');

    $user = User::factory()->create([
        'password' => null,
        'social_provider' => 'google',
        'social_provider_id' => 'google-user-id',
    ]);

    $response = $this
        ->actingAs($user)
        ->patch(route('update-account'), [
            'name' => 'New Display Name',
            'email' => 'ignored@example.com',
            'avatar' => UploadedFile::fake()->image('avatar.jpg'),
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('edit-account'));

    $user->refresh();

    expect($user->name)->toBe('New Display Name');
    expect($user->email)->not->toBe('ignored@example.com');
    expect($user->avatar)->toStartWith('avatars/');
    expect($user->avatar_type)->toBe('upload');
});

test('user can delete their account', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->delete(route('delete-account'), [
            'confirmation' => 'DELETE', 'password' => 'password',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('home'));

    $this->assertGuest();
    expect($user->fresh())->toBeNull();
});

test('correct password must be provided to delete account', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from(route('edit-account'))
        ->delete(route('delete-account'), [
            'password' => 'wrong-password',
        ]);

    $response
        ->assertSessionHasErrors('password')
        ->assertRedirect(route('edit-account'));

    expect($user->fresh())->not->toBeNull();
});

test('sso only user can delete their account without a password', function () {
    $user = User::factory()->create([
        'password' => null,
        'social_provider' => 'google',
        'social_provider_id' => 'google-user-id',
    ]);

    $response = $this
        ->actingAs($user)
        ->withSession(['deletion_challenge' => ['user' => $user->id, 'email' => $user->email, 'expires' => now()->addMinute()->timestamp, 'hash' => Hash::make('12345678')]])
        ->delete(route('delete-account'), ['confirmation' => 'DELETE', 'deletion_code' => '12345678']);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('home'));

    $this->assertGuest();
    expect($user->fresh())->toBeNull();
});

test('sensitive changes require fresh proof and verified email', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->patch(route('update-account'), ['name' => $user->name, 'email' => 'different@example.org'])->assertSessionHasErrors('current_password');
    $this->delete(route('delete-account'), ['password' => 'password'])->assertSessionHasErrors('confirmation');
    $user->forceFill(['password' => null, 'social_provider' => 'google', 'social_provider_id' => 'subject'])->save();
    $this->delete(route('delete-account'), ['confirmation' => 'DELETE', 'deletion_code' => '12345678'])->assertSessionHasErrors('deletion_code');
    $user->forceFill(['email_verified_at' => null])->save();
    $this->post(route('send-deletion-code'))->assertRedirect(route('verification.notice'));
    expect($user->fresh()->email)->toBe($user->email);
});

test('SSO codes are hashed short lived and consumed by the first attempt', function () {
    $user = User::factory()->create(['password' => null, 'social_provider' => 'google', 'social_provider_id' => 'subject']);
    $this->actingAs($user)->post(route('send-deletion-code'))->assertSessionHas('deletion_challenge');
    $challenge = session('deletion_challenge');
    expect($challenge['user'])->toBe($user->id)->and($challenge['hash'])->not->toBeNumeric();
    $this->travel(6)->minutes();
    $challenge['hash'] = Hash::make('12345678');
    $this->withSession(['deletion_challenge' => $challenge])->delete(route('delete-account'), ['confirmation' => 'DELETE', 'deletion_code' => '12345678'])
        ->assertSessionHasErrors('deletion_code')->assertSessionMissing('deletion_challenge');
    expect($user->fresh())->not->toBeNull();
});

test('an owner cannot orphan a group by deleting their profile', function () {
    $owner = User::factory()->create();
    $board = Scoreboard::create(['name' => 'Transfer', 'code' => 'OWNER1', 'owner_id' => $owner->id]);
    $this->actingAs($owner)->delete(route('delete-account'), ['password' => 'password', 'confirmation' => 'DELETE'])->assertSessionHasErrors('confirmation');
    expect($board->fresh()->owner_id)->toBe($owner->id);
});
test('deleting a profile cleans its upload on the public disk', function () {
    Storage::fake('public');
    Storage::disk('public')->put('avatars/former.png', 'fixture');
    $user = User::factory()->create(['avatar' => 'avatars/former.png', 'avatar_type' => 'upload']);
    $this->actingAs($user)->delete(route('delete-account'), ['password' => 'password', 'confirmation' => 'DELETE'])->assertSessionHasNoErrors();
    Storage::disk('public')->assertMissing('avatars/former.png');
});
