<?php

test('registration screen redirects to home modal', function () {
    $response = $this->get('/register');

    $response->assertRedirect('/');
});

test('new users can register with valid fields', function () {
    $response = $this->post('/register', [
        'name' => 'TestUser',
        'gender' => 'female',
        'birth_date' => now()->subYears(20)->toDateString(),
        'email' => 'test@example.com',
        'password' => 'StrongPass123!',
        'password_confirmation' => 'StrongPass123!',
        'is_adult' => true,
        'accept_terms' => true,
        'accept_pd' => true,
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('verification.notice'));
});

test('new users can register with numbers and underscores in username', function () {
    $response = $this->post('/register', [
        'name' => 'cool_user_123',
        'gender' => 'female',
        'birth_date' => now()->subYears(20)->toDateString(),
        'email' => 'cool_123@example.com',
        'password' => 'StrongPass123!',
        'password_confirmation' => 'StrongPass123!',
        'is_adult' => true,
        'accept_terms' => true,
        'accept_pd' => true,
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('verification.notice'));
    $this->assertDatabaseHas('users', ['name' => 'cool_user_123']);
});

test('registration rejects weak passwords', function () {
    $response = $this->post('/register', [
        'name' => 'WeakPassUser',
        'gender' => 'female',
        'birth_date' => now()->subYears(20)->toDateString(),
        'email' => 'weak@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'is_adult' => true,
        'accept_terms' => true,
        'accept_pd' => true,
    ]);

    $this->assertGuest();
    $response->assertSessionHasErrors('password');
});

test('registration rejects users under 18 years old', function () {
    $response = $this->post('/register', [
        'name' => 'YoungUser',
        'gender' => 'male',
        'birth_date' => now()->subYears(17)->toDateString(),
        'email' => 'young@example.com',
        'password' => 'StrongPass123!',
        'password_confirmation' => 'StrongPass123!',
    ]);

    $this->assertGuest();
    $response->assertSessionHasErrors('birth_date');
});

test('registration rejects username with spaces', function () {
    $response = $this->post('/register', [
        'name' => 'User With Spaces',
        'gender' => 'male',
        'birth_date' => now()->subYears(20)->toDateString(),
        'email' => 'spaces@example.com',
        'password' => 'StrongPass123!',
        'password_confirmation' => 'StrongPass123!',
    ]);

    $this->assertGuest();
    $response->assertSessionHasErrors('name');
});
