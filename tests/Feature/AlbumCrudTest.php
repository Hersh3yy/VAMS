<?php

declare(strict_types=1);

use App\Models\Album;
use App\Models\AlbumImage;
use App\Models\User;
use App\Services\ImageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery\MockInterface;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Storage::fake('spaces');

    $this->user = User::factory()->create([
        'is_approved' => true,
        'email_verified_at' => now(),
    ]);

    $this->otherUser = User::factory()->create([
        'is_approved' => true,
        'email_verified_at' => now(),
    ]);
});

it('allows authenticated user to view albums index', function (): void {
    $this->actingAs($this->user);

    // Create some albums for this user
    Album::factory()->count(3)->forUser($this->user)->create();
    // Create albums for other users (should not appear)
    Album::factory()->count(2)->forUser($this->otherUser)->create();

    $response = $this->get(route('albums.index'));

    $response->assertSuccessful();
    $response->assertInertia(fn (Assert $page): Assert => $page->component('Albums/Index')
        ->has('albums', 3) // Only user's albums
        ->has('entities', 3)
    );
});

it('prevents guest from viewing albums index', function (): void {
    $response = $this->get(route('albums.index'));
    $response->assertRedirect('/login');
});

it('allows authenticated user to view create album page', function (): void {
    $this->actingAs($this->user);

    $response = $this->get(route('albums.create'));

    $response->assertSuccessful();
    $response->assertInertia(fn (Assert $page): Assert => $page->component('Albums/Create')
    );
});

it('allows authenticated user to create album', function (): void {
    $this->actingAs($this->user);

    $albumData = [
        'title' => 'Test Album',
        'description' => 'This is a test album description.',
    ];

    $response = $this->post(route('albums.store'), $albumData);

    $response->assertRedirect();

    $this->assertDatabaseHas('albums', [
        'title' => 'Test Album',
        'description' => 'This is a test album description.',
        'user_id' => $this->user->id,
    ]);
});

it('stores the cover image and published flag when creating an album', function (): void {
    $this->actingAs($this->user)
        ->post(route('albums.store'), [
            'title' => 'Cooyah Swimwear',
            'published' => '0',
            'cover_image' => UploadedFile::fake()->image('cover.webp', 1200, 800)->size(700),
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $album = Album::where('title', 'Cooyah Swimwear')->firstOrFail();

    expect($album->published)->toBeFalse()
        ->and($album->cover_image_path)->not->toBeNull();
    expect(Storage::disk('spaces')->allFiles("albums/{$album->id}/cover"))->toHaveCount(1);
});

it('still creates the album and explains when the cover cannot be stored', function (): void {
    Exceptions::fake();
    $this->mock(ImageService::class, function (MockInterface $mock): void {
        $mock->shouldReceive('storeImage')->andThrow(new RuntimeException('spaces unreachable'));
    });

    $response = $this->actingAs($this->user)->post(route('albums.store'), [
        'title' => 'Outage album',
        'cover_image' => UploadedFile::fake()->image('cover.webp')->size(300),
    ]);

    $album = Album::where('title', 'Outage album')->firstOrFail();

    $response->assertRedirect(route('albums.show', $album))
        ->assertSessionHas('error', fn (string $message): bool => str_contains($message, 'cover image couldn\'t be saved')
            && ! str_contains($message, 'spaces unreachable'));
    expect(Album::where('title', 'Outage album')->count())->toBe(1);
    Exceptions::assertReported(RuntimeException::class);
});

it('shows the album model validation messages on create', function (): void {
    $this->actingAs($this->user)
        ->post(route('albums.store'), ['title' => ''])
        ->assertSessionHasErrors(['title' => 'The album title is required.']);
});

it('rejects a cover image larger than the plan upload limit on create', function (): void {
    $this->actingAs($this->user)
        ->post(route('albums.store'), [
            'title' => 'Too big',
            'cover_image' => UploadedFile::fake()->image('cover.jpg')->size(26 * 1024),
        ])
        ->assertSessionHasErrors('cover_image');

    $this->assertDatabaseMissing('albums', ['title' => 'Too big']);
});

it('validates required fields for album creation', function (): void {
    $this->actingAs($this->user);

    $response = $this->post(route('albums.store'), []);

    $response->assertStatus(302);
    $response->assertSessionHasErrors(['title']);
});

it('validates title length for album creation', function (): void {
    $this->actingAs($this->user);

    $response = $this->post(route('albums.store'), [
        'title' => str_repeat('a', 256), // Too long
        'description' => 'Valid description',
    ]);

    $response->assertStatus(302);
    $response->assertSessionHasErrors(['title']);
});

it('allows authenticated user to view album', function (): void {
    $this->actingAs($this->user);

    $album = Album::factory()->forUser($this->user)->create();

    // Add some images to the album
    AlbumImage::factory()->count(3)->forAlbum($album)->create();

    $response = $this->get(route('albums.show', $album));

    $response->assertSuccessful();
    $response->assertInertia(fn (Assert $page): Assert => $page->component('Albums/Show')
        ->has('Album')
        ->where('Album.id', $album->id)
        ->where('Album.title', $album->title)
        ->has('Album.images', 3)
    );
});

it('prevents user from viewing other users album', function (): void {
    $this->actingAs($this->user);

    $album = Album::factory()->forUser($this->otherUser)->create();

    $response = $this->get(route('albums.show', $album));

    $response->assertForbidden();
});

it('allows authenticated user to view edit album page', function (): void {
    $this->actingAs($this->user);

    $album = Album::factory()->forUser($this->user)->create();

    $response = $this->get(route('albums.edit', $album));

    $response->assertSuccessful();
    $response->assertInertia(fn (Assert $page): Assert => $page->component('Albums/Edit')
        ->has('Album')
        ->where('Album.id', $album->id)
    );
});

it('prevents user from editing other users album', function (): void {
    $this->actingAs($this->user);

    $album = Album::factory()->forUser($this->otherUser)->create();

    $response = $this->get(route('albums.edit', $album));

    $response->assertForbidden();
});

it('allows authenticated user to update album', function (): void {
    $this->actingAs($this->user);

    $album = Album::factory()->forUser($this->user)->create([
        'title' => 'Original Title',
        'description' => 'Original Description',
    ]);

    $updateData = [
        'title' => 'Updated Title',
        'description' => 'Updated Description',
    ];

    $response = $this->patch(route('albums.update', $album), $updateData);

    $response->assertRedirect();

    $album->refresh();
    expect($album->title)->toBe('Updated Title');
    expect($album->description)->toBe('Updated Description');
});

it('prevents user from updating other users album', function (): void {
    $this->actingAs($this->user);

    $album = Album::factory()->forUser($this->otherUser)->create();

    $response = $this->patch(route('albums.update', $album), [
        'title' => 'Hacked Title',
        'description' => 'Hacked Description',
    ]);

    $response->assertForbidden();
});

it('allows partial album updates without a title', function (): void {
    $this->actingAs($this->user);

    $album = Album::factory()->forUser($this->user)->create([
        'title' => 'Original Title',
    ]);

    $response = $this->patch(route('albums.update', $album), [
        'description' => 'Updated description only',
    ]);

    $response->assertRedirect();
    $response->assertSessionHasNoErrors();

    $album->refresh();

    expect($album->title)->toBe('Original Title')
        ->and($album->description)->toBe('Updated description only');
});

it('allows authenticated user to upload cover image', function (): void {
    $this->actingAs($this->user);

    $album = Album::factory()->forUser($this->user)->create();

    $coverImage = UploadedFile::fake()->image('cover.jpg', 800, 600);

    $response = $this->patch(route('albums.update', $album), [
        'title' => $album->title,
        'description' => $album->description,
        'cover_image' => $coverImage,
    ]);

    $response->assertRedirect();

    $album->refresh();
    expect($album->cover_image_path)->not->toBeNull();
});

it('validates cover image file type', function (): void {
    $this->actingAs($this->user);

    $album = Album::factory()->forUser($this->user)->create();

    $invalidFile = UploadedFile::fake()->create('document.pdf', 1000);

    $response = $this->patch(route('albums.update', $album), [
        'title' => $album->title,
        'description' => $album->description,
        'cover_image' => $invalidFile,
    ]);

    $response->assertStatus(302);
    $response->assertSessionHasErrors(['cover_image']);
});

it('allows authenticated user to delete album', function (): void {
    $this->actingAs($this->user);

    $album = Album::factory()->forUser($this->user)->create();

    $response = $this->delete(route('albums.destroy', $album));

    $response->assertRedirect();
    $this->assertModelMissing($album);
});

it('prevents user from deleting other users album', function (): void {
    $this->actingAs($this->user);

    $album = Album::factory()->forUser($this->otherUser)->create();

    $response = $this->delete(route('albums.destroy', $album));

    $response->assertForbidden();
    $this->assertModelExists($album);
});

it('deletes album images when deleting album', function (): void {
    $this->actingAs($this->user);

    $album = Album::factory()->forUser($this->user)->create();
    $images = AlbumImage::factory()->count(3)->forAlbum($album)->create();

    $response = $this->delete(route('albums.destroy', $album));

    $response->assertRedirect();
    $this->assertModelMissing($album);

    foreach ($images as $image) {
        $this->assertModelMissing($image);
    }
});

it('shows album with correct image ordering', function (): void {
    $this->actingAs($this->user);

    $album = Album::factory()->forUser($this->user)->create();

    // Create images with specific order
    $image1 = AlbumImage::factory()->forAlbum($album)->withOrder(2)->create();
    $image2 = AlbumImage::factory()->forAlbum($album)->withOrder(0)->create();
    $image3 = AlbumImage::factory()->forAlbum($album)->withOrder(1)->create();

    $response = $this->get(route('albums.show', $album));

    $response->assertSuccessful();
    $response->assertInertia(fn (Assert $page): Assert => $page->has('Album.images', 3)
        ->where('Album.images.0.id', $image2->id) // order 0
        ->where('Album.images.1.id', $image3->id) // order 1
        ->where('Album.images.2.id', $image1->id) // order 2
    );
});
