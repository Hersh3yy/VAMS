<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\EntryType;
use App\Services\Plans\PlanLimitService;
use Illuminate\Http\Request;
use Inertia\Middleware;
use Tighten\Ziggy\Ziggy;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => [
                'user' => $request->user() ? [
                    'id' => $request->user()->id,
                    'name' => $request->user()->name,
                    'email' => $request->user()->email,
                    'logo_url' => $request->user()->logo_url,
                    'is_admin' => $request->user()->is_admin,
                    'album_display_settings' => $request->user()->album_display_settings,
                    'allowed_entry_types' => $request->user()->allowedEntryTypes()->map(fn (EntryType $type): array => [
                        'id' => $type->id,
                        'name' => $type->name,
                        'slug' => $type->slug,
                        'description' => $type->description,
                    ]),
                ] : null,
            ],
            'plan' => fn (): ?array => $request->user()
                ? app(PlanLimitService::class)->summary($request->user())
                : null,
            'ziggy' => fn (): array => [
                ...(new Ziggy)->toArray(),
                'location' => $request->url(),
            ],
            // Pass CSRF token refresh if available (for post-login synchronization)
            'csrf_token_refresh' => session('csrf_token_refresh'),
            'theme_defaults' => [
                'main_color' => config('theme.default_main_color'),
                'secondary_color' => config('theme.default_secondary_color'),
            ],
            'flash' => [
                'success' => fn (): mixed => $request->session()->get('success'),
                'error' => fn (): mixed => $request->session()->get('error'),
                'message' => fn (): mixed => $request->session()->get('message'),
            ],
        ];
    }
}
