<?php

declare(strict_types=1);

use App\Models\Album;
use App\Models\User;
use App\Services\Plans\Plan;
use App\Services\Plans\PlanLimitService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->service = app(PlanLimitService::class);
});

it('resolves the free plan by default', function (): void {
    $user = User::factory()->create();

    expect($user->plan())->toBeInstanceOf(Plan::class)
        ->and($user->plan()->slug)->toBe('free')
        ->and($user->plan()->limit('albums'))->toBe(10);
});

it('falls back to the default plan for an unknown slug', function (): void {
    $user = User::factory()->create(['plan' => 'nonexistent']);

    expect($user->plan()->slug)->toBe(config('plans.default'));
});

it('reports unlimited remaining quota for a plan with a null limit', function (): void {
    $user = User::factory()->create(['plan' => 'pro']);

    expect($this->service->remaining($user, 'albums'))->toBeNull()
        ->and($this->service->hasReached($user, 'albums'))->toBeFalse();
});

it('counts current usage against the plan limit', function (): void {
    $user = User::factory()->create(['plan' => 'free']);
    Album::factory()->count(3)->forUser($user)->create();

    expect($this->service->remaining($user, 'albums'))->toBe(7)
        ->and($this->service->hasReached($user, 'albums'))->toBeFalse();
});

it('reports the limit as reached once usage meets the cap', function (): void {
    $user = User::factory()->create(['plan' => 'free']);
    Album::factory()->count(10)->forUser($user)->create();

    expect($this->service->hasReached($user, 'albums'))->toBeTrue()
        ->and($this->service->limitMessage($user, 'albums'))->toContain('10 albums');
});

it('throws for an unregistered resource key', function (): void {
    $user = User::factory()->create();

    $this->service->remaining($user, 'not-a-real-resource');
})->throws(InvalidArgumentException::class);

it('summarises usage and limits for the plan card', function (): void {
    $user = User::factory()->create(['plan' => 'free']);
    Album::factory()->count(6)->forUser($user)->create();

    $summary = $this->service->summary($user);

    expect($summary['slug'])->toBe('free')
        ->and($summary['name'])->toBe('Free')
        ->and($summary['usage']['albums'])->toBe(['used' => 6, 'limit' => 10])
        ->and($summary['usage']['mosaics'])->toBe(['used' => 0, 'limit' => 5])
        ->and($summary['upgrade_url'])->toBe(config('plans.upgrade_url'));
});

it('never reports an upload cap above the plan or the server limit', function (): void {
    $user = User::factory()->create(['plan' => 'pro']);
    $serverMb = intdiv((int) ini_get('upload_max_filesize') * (str_ends_with(strtoupper(ini_get('upload_max_filesize')), 'G') ? 1024 : 1), 1);

    expect($this->service->effectiveUploadSizeMb($user))
        ->toBeLessThanOrEqual(250)
        ->toBeLessThanOrEqual(max(1, $serverMb));
});

it('shares the plan summary with Inertia pages', function (): void {
    $user = User::factory()->create(['plan' => 'free', 'is_approved' => true, 'email_verified_at' => now()]);

    $this->actingAs($user)
        ->get(route('albums.index'))
        ->assertInertia(fn ($page) => $page
            ->where('plan.slug', 'free')
            ->where('plan.usage.albums.limit', 10));
});

it('gives legacy accounts unlimited resources and no upgrade nudge', function (): void {
    $user = User::factory()->create(['plan' => 'legacy']);
    Album::factory()->count(12)->forUser($user)->create();

    expect($user->plan()->name)->toBe('Legacy')
        ->and($this->service->hasReached($user, 'albums'))->toBeFalse()
        ->and($this->service->summary($user)['usage']['albums'])->toBe(['used' => 12, 'limit' => null]);
});
