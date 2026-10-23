<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Entry;
use App\Models\EntryType;
use App\Models\User;
use Database\Seeders\AdePlannerSeeder;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\File;

/**
 * Writes ade-artist and ade-event entries to one JSON file. hiren.ninja bundles
 * it as a fallback for when the VAMS API is unreachable.
 *
 *   php artisan ade:export storage/app/ade-planner-snapshot.json
 */
class AdeExport extends Command
{
    protected $signature = 'ade:export {path : Output file, relative to the project root}';

    protected $description = 'Export the synced ADE program as a JSON snapshot';

    public function handle(): int
    {
        $artists = $this->entries('ade-artist')->map(fn (Entry $entry): array => [
            'id' => $entry->id,
            'name' => $entry->title,
            'role' => $entry->content['role'] ?? 'artist',
            'subtitle' => $entry->content['subtitle'] ?? null,
            'country' => $entry->content['country'] ?? null,
            'spotifyId' => $entry->content['spotifyId'] ?? null,
            'adeUrl' => $entry->content['adeUrl'],
            'eventIds' => $entry->content['events'] ?? [],
            // Planner counters, for "What's left" ranking (how often searches found this artist).
            'hits' => (int) ($entry->content['hits'] ?? 0),
        ]);

        $events = $this->entries('ade-event')->map(fn (Entry $entry): array => [
            'id' => $entry->id,
            'title' => $entry->title,
            'program' => $entry->content['program'] ?? 'festival',
            'subtitle' => $entry->content['subtitle'] ?? null,
            'startsAt' => $entry->content['startsAt'],
            'endsAt' => $entry->content['endsAt'] ?? null,
            'venue' => $entry->content['venue'] ?? null,
            'categories' => $entry->content['categories'] ?? null,
            'soldOut' => (bool) ($entry->content['soldOut'] ?? false),
            'adeUrl' => $entry->content['adeUrl'],
            'lineup' => $entry->content['lineup'] ?? [],
            'ticketStatus' => $entry->content['ticketStatus'] ?? null,
            'ticketUrl' => $entry->content['ticketUrl'] ?? null,
            'ticketLabel' => $entry->content['ticketLabel'] ?? null,
            'genres' => $entry->content['genres'] ?? null,
            'eventTypes' => $entry->content['eventTypes'] ?? null,
            'area' => $entry->content['area'] ?? null,
            'address' => $entry->content['address'] ?? null,
            'tags' => $entry->content['tags'] ?? null,
            ...array_intersect_key($entry->content, array_flip([
                'kinds', 'what', 'topics', 'intent', 'timeOfDay', 'startWindow', 'isParty', 'access', 'format', 'durationMinutes', 'series', 'seriesDates', 'priceFrom', 'priceSource', 'vibe', 'size',
                // Planner counters, for "What's left" ranking.
                'favorites', 'opens', 'ticketClicks',
            ])),
        ]);

        $venues = $this->entries('ade-venue')->map(fn (Entry $entry): array => [
            'name' => $entry->title,
            ...array_intersect_key($entry->content, array_flip(['address', 'lat', 'lng', 'neighbourhood', 'area', 'acrossIj'])),
        ]);

        $path = base_path($this->argument('path'));
        File::ensureDirectoryExists(dirname($path));
        File::put($path, json_encode([
            'exportedAt' => now()->toIso8601String(),
            'artists' => $artists->values(),
            'events' => $events->values(),
            'venues' => $venues->values(),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        $this->info("Wrote {$artists->count()} artists and {$events->count()} events to {$path}");

        return self::SUCCESS;
    }

    /** @return Collection<int, Entry> */
    private function entries(string $slug): Collection
    {
        $type = EntryType::where('slug', $slug)->firstOrFail();

        $owner = User::where('email', AdePlannerSeeder::OWNER_EMAIL)->firstOrFail();

        return Entry::where('entry_type_id', $type->id)
            ->where('user_id', $owner->id)
            ->where('status', 'published')
            ->orderBy('order')
            ->get();
    }
}
