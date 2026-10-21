<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Outside local debug mode, users get a readable Error page or JSON with a
 * reference code instead of Laravel's bare "500 | Server Error", while the
 * exception itself is still reported for Telescope and the logs.
 */
beforeEach(function (): void {
    $this->withoutVite();
    config(['app.debug' => false]);

    Route::middleware('web')->get('/_test/boom', fn () => throw new RuntimeException('database exploded'));
    Route::middleware('web')->post('/_test/expired', fn () => throw new TokenMismatchException);
    Route::get('/api/_test/boom', fn () => throw new RuntimeException('database exploded'));

    $this->user = User::factory()->create(['is_approved' => true, 'email_verified_at' => now()]);
});

it('renders the Error page with a reference for a server error', function (): void {
    Exceptions::fake();

    $response = $this->actingAs($this->user)
        ->get('/_test/boom');

    $response->assertStatus(500)
        ->assertInertia(fn (Assert $page) => $page
            ->component('Error')
            ->where('status', 500)
            ->where('reference', $response->headers->get('X-Error-Reference')));

    expect($response->getContent())->not->toContain('database exploded');
    Exceptions::assertReported(RuntimeException::class);
});

it('renders the Error page for an unknown URL', function (): void {
    $this->get('/definitely-not-a-page')
        ->assertNotFound()
        ->assertInertia(fn (Assert $page) => $page->component('Error')->where('status', 404)->where('reference', null));
});

it('returns friendly JSON with a reference for API server errors', function (): void {
    $response = $this->getJson('/api/_test/boom');

    $response->assertStatus(500)->assertJsonStructure(['message', 'reference']);
    expect($response->json('message'))->not->toContain('database exploded')
        ->and($response->json('reference'))->toBe($response->headers->get('X-Error-Reference'));
});

it('sends an expired session back with a readable message instead of a 419 page', function (): void {
    $this->actingAs($this->user)
        ->from('/albums/create')
        ->post('/_test/expired')
        ->assertRedirect('/albums/create')
        ->assertSessionHas('error', fn (string $message): bool => str_contains($message, 'session expired'));
});

it('keeps detailed errors locally when debug is on', function (): void {
    config(['app.debug' => true]);

    $this->actingAs($this->user)
        ->get('/_test/boom')
        ->assertStatus(500)
        ->assertSee('database exploded');
});
