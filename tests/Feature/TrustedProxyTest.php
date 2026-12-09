<?php

declare(strict_types=1);

it('generates https urls when a proxy reports https', function (): void {
    $response = $this->withHeaders(['X-Forwarded-Proto' => 'https'])->get('/login');

    $response->assertOk();
    $response->assertSee('action="https://', false);
    $response->assertDontSee('action="http://', false);
});

it('keeps http urls when no proxy header is sent', function (): void {
    $response = $this->get('/login');

    $response->assertOk();
    $response->assertSee('action="http://', false);
});
