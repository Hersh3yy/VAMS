<?php

declare(strict_types=1);

use App\Models\Album;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/*
 * Regression for the Oct 2026 outage: production never ran the
 * add_plan_to_users_table migration, so `$this->plan` in HasPlan resolved
 * to the plan() method and threw "User::plan must return a relationship
 * instance" on every album create and image upload. A user row without a
 * `plan` attribute must fall back to the default plan instead.
 */
beforeEach(function (): void {
    Storage::fake('spaces');

    $created = User::factory()->create([
        'is_approved' => true,
        'email_verified_at' => now(),
    ]);

    Schema::table('users', function (Blueprint $table): void {
        $table->dropColumn('plan');
    });

    $this->user = User::query()->findOrFail($created->id);
});

it('resolves the default plan when the user row has no plan column', function (): void {
    expect($this->user->getAttributes())->not->toHaveKey('plan')
        ->and($this->user->plan()->slug)->toBe('free');
});

it('still creates albums when the plan column is missing', function (): void {
    $this->actingAs($this->user)
        ->post(route('albums.store'), ['title' => 'Cooyah Swimwear'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('albums', ['title' => 'Cooyah Swimwear', 'user_id' => $this->user->id]);
});

it('still accepts image uploads when the plan column is missing', function (): void {
    $album = Album::factory()->forUser($this->user)->create();

    $this->actingAs($this->user)
        ->postJson(route('albums.images.store', $album), [
            'images' => [UploadedFile::fake()->image('2.webp', 800, 600)->size(700)],
        ])
        ->assertSuccessful();

    $this->assertDatabaseHas('album_images', ['album_id' => $album->id]);
});
