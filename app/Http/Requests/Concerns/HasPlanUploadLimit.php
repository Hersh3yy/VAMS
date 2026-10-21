<?php

declare(strict_types=1);

namespace App\Http\Requests\Concerns;

use App\Models\User;
use App\Services\Plans\PlanLimitService;

/**
 * The per-file upload cap for the requesting user's plan, in kilobytes,
 * ready for a Laravel `max:` rule.
 */
trait HasPlanUploadLimit
{
    protected function planUploadLimitKb(): int
    {
        $user = $this->user();

        if (! $user instanceof User) {
            abort(401);
        }

        return $this->container->make(PlanLimitService::class)->maxUploadSizeKb($user);
    }
}
