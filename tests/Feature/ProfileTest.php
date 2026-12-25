<?php

use App\Models\User;

test('profile page is displayed', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->get('/settings');

    $response->assertOk();
});

test('profile information can be updated', function () {
    $user = User::factory()->create(['name' => 'OriginalUser']);

    $response = $this
        ->actingAs($user)
        ->patch('/settings', [
            'name' => 'TestUser',
            'email' => 'test@example.com',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('verification.notice'));

    $user->refresh();

    // Login cannot be changed
    $this->assertSame('OriginalUser', $user->name);
    $this->assertSame('test@example.com', $user->email);
    $this->assertNull($user->email_verified_at);
});

test('profile header update cannot change user name/login', function () {
    $user = User::factory()->create(['name' => 'FixedLogin', 'gender' => 'male']);

    $response = $this
        ->actingAs($user)
        ->patch(route('profile.update.header'), [
            'name' => 'NewHackedLogin',
            'gender' => 'female',
        ]);

    $response->assertRedirect();
    $user->refresh();
    $this->assertSame('FixedLogin', $user->name);
    $this->assertSame('female', $user->gender);
});

test('email verification status is unchanged when the email address is unchanged', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch('/settings', [
            'name' => 'TestUser',
            'email' => $user->email,
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('settings.edit'));

    $this->assertNotNull($user->refresh()->email_verified_at);
});

test('user can delete their account', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->delete('/settings', [
            'password' => 'password',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect('/');

    $this->assertGuest();
    $this->assertTrue($user->fresh()->trashed());
});

test('correct password must be provided to delete account', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from('/settings')
        ->delete('/settings', [
            'password' => 'wrong-password',
        ]);

    $response
        ->assertSessionHasErrors('password')
        ->assertRedirect('/settings');

    $this->assertFalse($user->fresh()->trashed());
});
