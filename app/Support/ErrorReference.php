<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Throwable;

/**
 * A short per-request code shown to users when something breaks.
 *
 * It rides along in Laravel's Context, so it lands in every log line, and
 * Telescope tags each entry with `ref:<code>`. A user quoting the code is
 * one Telescope tag search away from the exact exception and request.
 */
final class ErrorReference
{
    public const CONTEXT_KEY = 'error_reference';

    public static function current(): string
    {
        $reference = Context::get(self::CONTEXT_KEY);

        if (! is_string($reference)) {
            $reference = strtoupper(Str::random(8));
            Context::add(self::CONTEXT_KEY, $reference);
        }

        return $reference;
    }

    /**
     * Report an exception we recovered from (so it still reaches Telescope
     * and the logs) and return a user-safe message carrying the reference.
     */
    public static function report(Throwable $exception, string $userMessage): string
    {
        $reference = self::current();

        report($exception);

        return "{$userMessage} (reference {$reference})";
    }
}
