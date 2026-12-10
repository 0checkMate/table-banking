<?php

declare(strict_types=1);

use App\Models\User;

it('shows the product description and auth links to guests', function (): void {
    $response = $this->get('/');

    $response->assertOk();
    $response->assertSee('record-keeping', false);
    $response->assertSee('href="'.route('login').'"', false);
    $response->assertSee('href="'.route('register').'"', false);
    $response->assertDontSee('href="'.route('dashboard').'"', false);
});

it('shows a dashboard link instead of auth links to signed-in users', function (): void {
    $response = $this->actingAs(User::factory()->create())->get('/');

    $response->assertOk();
    $response->assertSee('record-keeping', false);
    $response->assertSee('href="'.route('dashboard').'"', false);
    $response->assertDontSee('href="'.route('register').'"', false);
});
