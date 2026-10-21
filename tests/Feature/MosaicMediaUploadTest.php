<?php

declare(strict_types=1);

use App\Models\Mosaic;
use App\Models\User;
use App\Services\ImageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Storage::fake('spaces');

    $this->user = User::factory()->create([
        'is_approved' => true,
        'email_verified_at' => now(),
    ]);

    $this->mosaic = Mosaic::factory()->create([
        'user_id' => $this->user->id,
    ]);
});

it('allows authenticated user to upload media to mosaic', function (): void {
    $this->actingAs($this->user);

    $file = UploadedFile::fake()->image('test-image.jpg', 800, 600)->size(1000);

    $response = $this->postJson(route('mosaics.media.upload', $this->mosaic), [
        'media' => $file,
    ]);

    $response->assertSuccessful()
        ->assertJson([
            'success' => true,
        ])
        ->assertJsonStructure([
            'success',
            'data' => [
                'path',
                'type',
                'mime_type',
                'original_name',
                'size',
            ],
        ]);
});

it('can upload video to mosaic', function (): void {
    $this->actingAs($this->user);

    $video = UploadedFile::fake()->create('test-video.mp4', 5000, 'video/mp4');

    $response = $this->postJson(route('mosaics.media.upload', $this->mosaic), [
        'media' => $video,
    ]);

    $response->assertSuccessful()
        ->assertJson([
            'success' => true,
            'data' => [
                'type' => 'video',
                'mime_type' => 'video/mp4',
            ],
        ]);
});

it('prevents unauthorized user from uploading to mosaic', function (): void {
    $otherUser = User::factory()->create(['is_approved' => true]);
    $this->actingAs($otherUser);

    $file = UploadedFile::fake()->image('test.jpg');

    $response = $this->postJson(route('mosaics.media.upload', $this->mosaic), [
        'media' => $file,
    ]);

    $response->assertForbidden();
});

it('prevents guest from uploading media', function (): void {
    $file = UploadedFile::fake()->image('test.jpg');

    $response = $this->postJson(route('mosaics.media.upload', $this->mosaic), [
        'media' => $file,
    ]);

    $response->assertUnauthorized();
});

it('validates file types on upload', function (): void {
    $this->actingAs($this->user);

    $invalidFile = UploadedFile::fake()->create('document.pdf', 1000);

    $response = $this->postJson(route('mosaics.media.upload', $this->mosaic), [
        'media' => $invalidFile,
    ]);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['media']);
});

it('validates file size on upload', function (): void {
    $this->actingAs($this->user);

    // Create file larger than 30MB limit
    $largeFile = UploadedFile::fake()->image('large.jpg')->size(31 * 1024); // 31MB

    $response = $this->postJson(route('mosaics.media.upload', $this->mosaic), [
        'media' => $largeFile,
    ]);

    // Note: Backend no longer validates file size - this is handled client-side or by infrastructure
    $response->assertSuccessful();
})->skip('Backend file size validation removed per user request');

it('requires media file for upload', function (): void {
    $this->actingAs($this->user);

    $response = $this->postJson(route('mosaics.media.upload', $this->mosaic), []);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['media']);
});

it('handles upload errors gracefully', function (): void {
    $this->actingAs($this->user);

    // Mock ImageService to throw an exception
    $this->mock(ImageService::class, function (MockInterface $mock): void {
        $mock->shouldReceive('storeImage')
            ->andThrow(new Exception('Storage failed'));
    });

    $file = UploadedFile::fake()->image('test.jpg');

    Exceptions::fake();

    $response = $this->postJson(route('mosaics.media.upload', $this->mosaic), [
        'media' => $file,
    ]);

    // The user gets a safe message plus a reference; the real error goes to
    // the exception handler (Telescope/logs) instead of the response body.
    $response->assertStatus(500)
        ->assertJsonPath('success', false)
        ->assertJsonStructure(['reference']);
    expect($response->json('message'))->not->toContain('Storage failed')
        ->toContain($response->json('reference'));
    Exceptions::assertReported(fn (Exception $e): bool => $e->getMessage() === 'Storage failed');
});

it('returns webp url when available', function (): void {
    $this->actingAs($this->user);

    // Mock ImageService to return WebP URL
    $this->mock(ImageService::class, function (MockInterface $mock): void {
        $mock->shouldReceive('storeImage')
            ->andReturn([
                'url' => 'https://example.com/image.jpg',
                'webp_url' => 'https://example.com/image.webp',
            ]);
    });

    $file = UploadedFile::fake()->image('test.jpg');

    $response = $this->postJson(route('mosaics.media.upload', $this->mosaic), [
        'media' => $file,
    ]);

    $response->assertSuccessful()
        ->assertJsonPath('data.webp_url', 'https://example.com/image.webp');
});
