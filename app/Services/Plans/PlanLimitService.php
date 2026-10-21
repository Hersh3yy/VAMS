<?php

declare(strict_types=1);

namespace App\Services\Plans;

use App\Models\User;
use InvalidArgumentException;

/**
 * Gates resource creation against the current user's plan limits.
 *
 * Resources are identified by the same key used for both the
 * config/plans.php limit and the strategy registered for it (e.g.
 * "albums", "mosaics", "entries"), so adding a new limited resource is
 * just: add a config key + register a UsageStrategy below.
 */
final class PlanLimitService
{
    /**
     * @param  array<string, UsageStrategy>  $strategies
     */
    public function __construct(private readonly array $strategies) {}

    /**
     * Remaining quota for a resource, or null when the plan is unlimited.
     */
    public function remaining(User $user, string $resource): ?int
    {
        $strategy = $this->strategyFor($resource);
        $limit = $user->plan()->limit($strategy->limitKey());

        if ($limit === null) {
            return null;
        }

        return max(0, $limit - $strategy->currentUsage($user));
    }

    /**
     * Whether the user has already reached (or exceeded) their plan limit.
     */
    public function hasReached(User $user, string $resource): bool
    {
        return $this->remaining($user, $resource) === 0;
    }

    /**
     * A user-facing message describing the reached limit, for flashing back
     * to the UI when a create action is blocked.
     */
    public function limitMessage(User $user, string $resource): string
    {
        $strategy = $this->strategyFor($resource);
        $limit = $user->plan()->limit($strategy->limitKey());

        return "You've reached your {$user->plan()->name} plan's limit of {$limit} {$strategy->resourceLabel()}. Upgrade your plan to add more.";
    }

    /**
     * The per-file upload size cap for the user's plan, in kilobytes, for use
     * directly in a Laravel `max:` validation rule (which expects KB).
     */
    public function maxUploadSizeKb(User $user): int
    {
        $maxMb = $user->plan()->limit('max_upload_size_mb') ?? 25;

        return $maxMb * 1024;
    }

    /**
     * The upload cap that actually applies, in MB: the plan's limit, but
     * never more than the server's own upload_max_filesize.
     */
    public function effectiveUploadSizeMb(User $user): int
    {
        $planMb = intdiv($this->maxUploadSizeKb($user), 1024);
        $serverMb = $this->serverUploadLimitMb();

        return $serverMb === null ? $planMb : min($planMb, $serverMb);
    }

    /**
     * Plan name, per-resource usage and the effective upload cap, shaped for
     * the frontend's plan card.
     *
     * @return array{slug: string, name: string, usage: array<string, array{used: int, limit: int|null}>, max_upload_mb: int, upgrade_url: string|null}
     */
    public function summary(User $user): array
    {
        $usage = [];

        foreach ($this->strategies as $resource => $strategy) {
            $usage[$resource] = [
                'used' => $strategy->currentUsage($user),
                'limit' => $user->plan()->limit($strategy->limitKey()),
            ];
        }

        return [
            'slug' => $user->plan()->slug,
            'name' => $user->plan()->name,
            'usage' => $usage,
            'max_upload_mb' => $this->effectiveUploadSizeMb($user),
            'upgrade_url' => config('plans.upgrade_url'),
        ];
    }

    private function serverUploadLimitMb(): ?int
    {
        $raw = trim((string) ini_get('upload_max_filesize'));

        if ($raw === '' || $raw === '0' || $raw === '-1') {
            return null;
        }

        $bytes = match (strtoupper(substr($raw, -1))) {
            'G' => (int) $raw * 1024 ** 3,
            'M' => (int) $raw * 1024 ** 2,
            'K' => (int) $raw * 1024,
            default => (int) $raw,
        };

        return max(1, intdiv($bytes, 1024 ** 2));
    }

    private function strategyFor(string $resource): UsageStrategy
    {
        return $this->strategies[$resource]
            ?? throw new InvalidArgumentException("No plan usage strategy registered for resource [{$resource}].");
    }
}
