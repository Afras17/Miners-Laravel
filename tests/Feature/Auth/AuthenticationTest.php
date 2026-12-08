<?php

use App\Models\User;

it('renders the login screen', function () {
    $this->get(route('login'))->assertOk();
});

it('logs in a user without 2FA', function () {
    $user = User::factory()->create();

    $this->post('/login', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertSessionHasNoErrors()
        ->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticatedAs($user);
});

it('does not log in with a wrong password', function () {
    $user = User::factory()->create();

    $this->post('/login', [
        'email' => $user->email,
        'password' => 'wrong-password',
    ])->assertSessionHasErrors('email');

    $this->assertGuest();
});

it('logs a user out', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post('/logout')->assertRedirect(route('home'));

    $this->assertGuest();
});

it('redirects guests away from protected pages', function (string $path) {
    $this->get($path)->assertRedirect(route('login'));
})->with(['/dashboard', '/settings/security']);

it('rate limits login after 5 attempts', function () {
    $user = User::factory()->create();
    $attempt = fn () => $this->post('/login', [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    foreach (range(1, 5) as $i) {
        $attempt()->assertSessionHasErrors('email');
    }

    $attempt()->assertStatus(429);
    $this->assertGuest();
});
