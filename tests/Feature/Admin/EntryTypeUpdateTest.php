<?php

declare(strict_types=1);

use App\Models\EntryType;
use App\Models\User;

// 2026-12-02: saving an entry type in the admin re-derived its slug from the
// name ("Project" -> `project`, Itamar's "Projects" -> `projects`), breaking
// every site that reads /api/entries/by-type/{slug}, and dropped field_config
// keys the rules did not list (allow_reorder, rows, a nested select's options).

function entryTypeAdmin(): User
{
    return User::factory()->create(['is_admin' => true, 'is_approved' => true, 'email_verified_at' => now()]);
}

it('keeps the slug when an entry type is renamed', function (): void {
    $type = EntryType::create(['name' => 'Projects', 'slug' => 'ig-projects', 'field_config' => [
        ['name' => 'title', 'type' => 'text', 'label' => 'Title', 'required' => true],
    ], 'is_active' => true]);

    $this->actingAs(entryTypeAdmin())
        ->patch(route('admin.entry-types.update', $type), [
            'name' => 'Projects (Itamar)',
            'description' => null,
            'field_config' => $type->field_config,
            'is_active' => true,
        ])
        ->assertRedirect(route('admin.entry-types.index'));

    expect($type->fresh())
        ->slug->toBe('ig-projects')
        ->name->toBe('Projects (Itamar)');
});

it('keeps field_config keys the editor sends that the rules did not list', function (): void {
    $config = [
        ['name' => 'body', 'type' => 'textarea', 'label' => 'Body', 'required' => false, 'rows' => 8],
        ['name' => 'tabs', 'type' => 'repeatable', 'label' => 'Tabs', 'required' => false, 'allow_reorder' => true,
            'fields' => [
                ['name' => 'key', 'type' => 'select', 'label' => 'Tab', 'required' => true, 'options' => ['short', 'story', 'hood']],
                ['name' => 'text', 'type' => 'textarea', 'label' => 'Text', 'required' => false, 'rows' => 4],
            ]],
    ];
    $type = EntryType::create(['name' => 'Probe', 'slug' => 'probe', 'field_config' => [
        ['name' => 'body', 'type' => 'textarea', 'label' => 'Body', 'required' => false],
    ], 'is_active' => true]);

    $this->actingAs(entryTypeAdmin())
        ->patch(route('admin.entry-types.update', $type), [
            'name' => 'Probe', 'description' => null, 'field_config' => $config, 'is_active' => true,
        ])
        ->assertRedirect(route('admin.entry-types.index'));

    $saved = $type->fresh()->field_config;
    expect($saved[0]['rows'])->toBe(8)
        ->and($saved[1]['allow_reorder'])->toBeTrue()
        ->and($saved[1]['fields'][0]['options'])->toBe(['short', 'story', 'hood'])
        ->and($saved[1]['fields'][1]['rows'])->toBe(4);
});
