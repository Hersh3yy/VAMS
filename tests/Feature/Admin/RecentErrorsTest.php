<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

function recordTelescopeException(string $class, string $message, string $reference, string $at): void
{
    DB::table('telescope_entries')->insert([
        'uuid' => (string) Str::uuid(),
        'batch_id' => (string) Str::uuid(),
        'type' => 'exception',
        'should_display_on_index' => true,
        'content' => json_encode(['class' => $class, 'message' => $message, 'context' => ['reference' => $reference]]),
        'created_at' => $at,
    ]);
}

it('shows grouped recent exceptions from Telescope on the admin dashboard', function (): void {
    $admin = User::factory()->create(['is_admin' => true, 'is_approved' => true, 'email_verified_at' => now()]);

    recordTelescopeException('LogicException', 'App\Models\User::plan must return a relationship instance.', 'AAAA1111', now()->subHours(2)->toDateTimeString());
    recordTelescopeException('LogicException', 'App\Models\User::plan must return a relationship instance.', 'BBBB2222', now()->subHour()->toDateTimeString());
    recordTelescopeException('RuntimeException', 'Old and out of range', 'CCCC3333', now()->subDays(10)->toDateTimeString());

    $this->actingAs($admin)
        ->get(route('admin.dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Dashboard')
            ->where('recentErrors.last_24h', 2)
            ->where('recentErrors.last_7d', 2)
            ->has('recentErrors.groups', 1)
            ->where('recentErrors.groups.0.class', 'LogicException')
            ->where('recentErrors.groups.0.count', 2)
            ->where('recentErrors.groups.0.reference', 'BBBB2222'));
});
