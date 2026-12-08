<?php

use App\Models\User;

it('renders the registration screen', function () {
    $this->get(route('register'))->assertOk();
});

it('registers a new user and logs them in', function () {
    $response = $this->post('/register', [
        'name' => 'John Doe',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $response->assertSessionHasNoErrors()
        ->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticated();
    expect(User::where('email', 'test@example.com')->exists())->toBeTrue();

    // AC-1: they land on the dashboard, with no email verification gate.
    $this->get(route('dashboard'))->assertOk();
});

it('rejects registration with an email that is already taken', function () {
    User::factory()->create(['email' => 'taken@example.com']);

    $this->post('/register', [
        'name' => 'Jane Doe',
        'email' => 'taken@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertSessionHasErrors('email');

    $this->assertGuest();
});
