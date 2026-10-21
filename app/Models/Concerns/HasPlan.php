<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Services\Plans\Plan;

/**
 * Resolves the subscription Plan a user is entitled to.
 *
 * Reads from the `plan` column today; once billing lands, the same
 * `plan()` accessor can instead resolve the slug from the user's active
 * Cashier subscription without changing any entitlement check call site.
 */
trait HasPlan
{
    public function plan(): Plan
    {
        // Read the raw attribute: `$this->plan` falls through to this very
        // method (and throws) whenever the row has no `plan` key, e.g. when
        // the column's migration hasn't run yet.
        return Plan::for($this->getAttributes()['plan'] ?? null);
    }
}
