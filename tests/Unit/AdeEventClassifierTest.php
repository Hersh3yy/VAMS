<?php

declare(strict_types=1);

use App\Support\Ade\AdeEventClassifier;

$base = ['startsAt' => '2026-10-22T19:00:00+02:00', 'endsAt' => '2026-10-22T22:30:00+02:00', 'tags' => []];

it('keeps club nights, daytime raves and concerts as parties', function () use ($base): void {
    expect(AdeEventClassifier::classify([...$base, 'title' => 'Drumcode', 'eventTypes' => ['Nighttime events'], 'genres' => ['Techno']])['intent'])->toBe('party')
        ->and(AdeEventClassifier::classify([...$base, 'title' => 'Audio Obscura x EXHALE', 'eventTypes' => ['Daytime events'], 'genres' => ['Techno']])['isParty'])->toBeTrue()
        ->and(AdeEventClassifier::classify([...$base, 'title' => 'Paul Kalkbrenner LIVE', 'eventTypes' => ['Live Performances'], 'genres' => ['Techno']])['isParty'])->toBeTrue();
});

it('sends talks, meetups and exhibitions to daytime with an intent', function () use ($base): void {
    expect(AdeEventClassifier::classify([...$base, 'title' => 'VOYA Business & Networking Event', 'eventTypes' => ['Daytime events'], 'genres' => ['House']]))
        ->toMatchArray(['isParty' => false, 'intent' => 'meet'])
        ->and(AdeEventClassifier::classify([...$base, 'title' => 'Slam Bam! A Photography Exhibition', 'eventTypes' => ['Exhibitions'], 'genres' => []])['intent'])->toBe('listen')
        ->and(AdeEventClassifier::classify([...$base, 'title' => 'Meet The Labels & A&Rs (talk)', 'eventTypes' => [], 'genres' => []])['intent'])->toBe('learn');
});

it('marks long events as drop-ins and fixed slots as sessions', function () use ($base): void {
    expect(AdeEventClassifier::classify([...$base, 'title' => 'Tomorrowland Expo', 'eventTypes' => ["Showcases & Expo's"], 'startsAt' => '2026-10-22T10:00:00+02:00', 'endsAt' => '2026-10-22T18:00:00+02:00']))
        ->toMatchArray(['format' => 'drop-in', 'durationMinutes' => 480])
        ->and(AdeEventClassifier::classify([...$base, 'title' => 'Panel talk', 'eventTypes' => []])['format'])->toBe('session');
});

it('treats unscheduled ADE Pro sessions as time TBA and never a party', function (): void {
    $session = ['program' => 'pro', 'title' => 'Meet The AI Players', 'eventTypes' => [], 'tags' => [], 'genres' => ['Techno'],
        'startsAt' => '2026-10-22T12:00:00+02:00', 'endsAt' => '2026-10-22T12:00:00+02:00'];

    expect(AdeEventClassifier::classify($session))
        ->toMatchArray(['isParty' => false, 'timeOfDay' => 'tba', 'format' => 'tba', 'access' => 'pro', 'durationMinutes' => null]);
});

it('treats 00:00-23:59 installations as all day drop-ins', function (): void {
    expect(AdeEventClassifier::classify(['title' => 'Heliotrope installation', 'eventTypes' => ['Exhibitions'], 'tags' => [],
        'startsAt' => '2026-10-21T00:00:00+02:00', 'endsAt' => '2026-10-21T23:59:00+02:00']))
        ->toMatchArray(['timeOfDay' => 'all-day', 'format' => 'drop-in']);
});

it('groups the same event at the same venue into one series key', function (): void {
    expect(AdeEventClassifier::seriesKey('Het Ei by Touki Delphine', 'ADE Lab Village'))
        ->toBe(AdeEventClassifier::seriesKey('Het Ei  by Touki Delphine!', 'ADE Lab Village'))
        ->not->toBe(AdeEventClassifier::seriesKey('Het Ei by Touki Delphine', 'Paradiso'));
});

it('gives no duration when ADE lists the end before the start', function (): void {
    expect(AdeEventClassifier::durationMinutes('2026-10-22T13:00:00+02:00', '2026-09-22T17:00:00+02:00'))->toBeNull();
});

it('splits interviews off talks, but only for talks and ADE Pro', function () use ($base): void {
    $pro = [...$base, 'program' => 'pro', 'eventTypes' => ['Keynotes, Talks & Panels'], 'genres' => []];

    expect(AdeEventClassifier::kinds([...$pro, 'title' => 'Luciano In Conversation with Marcel Dettman']))->toBe(['interviews'])
        ->and(AdeEventClassifier::kinds([...$pro, 'title' => 'Nastia meets Thys (Noisia): Underground Forever']))->toBe(['interviews'])
        ->and(AdeEventClassifier::kinds([...$pro, 'title' => "'The Industry We Want to Build' with Troy Carter"]))->toBe(['interviews'])
        ->and(AdeEventClassifier::kinds([...$pro, 'title' => 'Busy Signal Campfire Q&A']))->toBe(['interviews'])
        ->and(AdeEventClassifier::kinds([...$pro, 'title' => 'The State of the Live Industry: One Year On']))->toBe(['talks'])
        ->and(AdeEventClassifier::classify([...$base, 'title' => 'DJ International Records: Chicago Meets Amsterdam', 'eventTypes' => ['Daytime events'], 'genres' => ['House']])['isParty'])->toBeTrue();
});

it('keeps Meet the... sessions apart from general networking', function () use ($base): void {
    expect(AdeEventClassifier::classify([...$base, 'program' => 'pro', 'title' => 'Meet The Agents', 'eventTypes' => ['Networking events'], 'tags' => ['Meet the... Sessions', 'Networking']]))
        ->toMatchArray(['kinds' => ['meet-the'], 'intent' => 'meet']);
});

it('files brand demos as gear and ADE Lab Discovery as free', function () use ($base): void {
    expect(AdeEventClassifier::classify([...$base, 'program' => 'pro', 'title' => 'Gear Test Lab - Wednesday', 'eventTypes' => ['Brand demo'], 'tags' => ['Gear', 'Lab Discovery', 'ADE Lab']]))
        ->toMatchArray(['kinds' => ['gear'], 'intent' => 'learn', 'access' => 'free'])
        ->and(AdeEventClassifier::kinds([...$base, 'title' => 'Meet the Makers | Bitwig', 'eventTypes' => ['Music Culture']]))->toBe(['gear', 'culture']);
});

it('keeps concerts as parties now live performances are their own kind', function () use ($base): void {
    expect(AdeEventClassifier::classify([...$base, 'title' => 'Orchestra meets Techno', 'eventTypes' => ['Live Performances'], 'genres' => ['Techno']])['isParty'])->toBeTrue()
        ->and(AdeEventClassifier::classify([...$base, 'program' => 'pro', 'title' => 'Demolition XXIX', 'eventTypes' => ['Live Performances'], 'genres' => []]))
        ->toMatchArray(['kinds' => ['performances'], 'intent' => 'listen', 'isParty' => false]);
});

it('tells laid-back parties (concert hall, church, listening) from club nights', function () use ($base): void {
    $night = ['startsAt' => '2026-10-23T20:00:00+02:00', 'endsAt' => '2026-10-23T22:00:00+02:00'];
    expect(AdeEventClassifier::classify([...$base, ...$night, 'title' => 'Sonic Journey', 'venue' => 'Concertgebouw', 'eventTypes' => ['Nighttime events'], 'genres' => ['House']])['vibe'])->toBe('laid-back')
        ->and(AdeEventClassifier::classify([...$base, ...$night, 'title' => 'GLASS & Beyond', 'venue' => 'Zuiderkerk', 'genres' => ['Beyond the Dancefloor', 'Classic']])['vibe'])->toBe('laid-back')
        ->and(AdeEventClassifier::classify([...$base, ...$night, 'title' => 'Techno night', 'venue' => 'Shelter', 'eventTypes' => ['Club nights'], 'genres' => ['Techno']])['vibe'])->toBe('club')
        // A church rave that runs until 05:00 is still a club night.
        ->and(AdeEventClassifier::classify([...$base, 'startsAt' => '2026-10-23T23:00:00+02:00', 'endsAt' => '2026-10-24T05:00:00+02:00', 'title' => 'Church rave', 'venue' => 'Westerkerk', 'genres' => ['Techno']])['vibe'])->toBe('club')
        ->and(AdeEventClassifier::classify([...$base, 'program' => 'pro', 'title' => 'A talk', 'venue' => 'Felix Meritis', 'eventTypes' => ['Keynotes, Talks & Panels']])['vibe'])->toBeNull();
});

it('reads venue size from ADE labels', function () use ($base): void {
    expect(AdeEventClassifier::classify([...$base, 'title' => 'X', 'eventTypes' => ['Nighttime events', 'Intimate venues'], 'genres' => ['House']])['size'])->toBe('intimate')
        ->and(AdeEventClassifier::size(['eventTypes' => ['Warehouses']]))->toBe('large')
        ->and(AdeEventClassifier::size(['eventTypes' => ['Club nights']]))->toBeNull();
});

it('says what an event is in Find events words', function () use ($base): void {
    expect(AdeEventClassifier::classify([...$base, 'title' => 'Drumcode', 'eventTypes' => ['Club nights'], 'genres' => ['Techno']])['what'])->toBe(['parties'])
        ->and(AdeEventClassifier::classify([...$base, 'title' => 'DJ Mag In Conversation: Octo Octa', 'program' => 'pro', 'eventTypes' => []])['what'])->toBe(['talks'])
        ->and(AdeEventClassifier::classify([...$base, 'title' => 'Brand Demo: Suno Studio', 'eventTypes' => ['Brand demo']])['what'])->toBe(['demos'])
        ->and(AdeEventClassifier::classify([...$base, 'title' => 'Morning Coffee at the Weeztix Hub', 'program' => 'pro', 'eventTypes' => []])['what'])->toBe(['networking']);
});

it('classifies ADE Lab tracks and installations that had no kind', function () use ($base): void {
    expect(AdeEventClassifier::classify([...$base, 'title' => 'Mentor Lab | Producer Track group B3', 'eventTypes' => [], 'tags' => ['Lab On Track']])['kinds'])->toBe(['masterclasses'])
        ->and(AdeEventClassifier::classify([...$base, 'title' => 'Heliotrope by Heleen Blanken', 'eventTypes' => [], 'tags' => ['Lab Discovery']])['what'])->toBe(['art'])
        ->and(AdeEventClassifier::classify([...$base, 'title' => 'Music Hackspace Hub - Thursday', 'eventTypes' => [], 'tags' => ['Lab Discovery']])['kinds'])->toContain('gear');
});

it('puts the start in a daytime, evening or late window', function (): void {
    $at = fn (string $start): string => AdeEventClassifier::classify(['title' => 'X', 'startsAt' => $start, 'endsAt' => null])['startWindow'];
    expect($at('2026-10-22T15:00:00+02:00'))->toBe('daytime')
        ->and($at('2026-10-22T20:00:00+02:00'))->toBe('evening')
        ->and($at('2026-10-22T23:00:00+02:00'))->toBe('late')
        ->and($at('2026-10-23T01:00:00+02:00'))->toBe('late')
        ->and(AdeEventClassifier::classify(['title' => 'X', 'startsAt' => '2026-10-22T00:00:00+02:00', 'endsAt' => '2026-10-22T23:59:00+02:00'])['startWindow'])->toBe('all-day');
});
