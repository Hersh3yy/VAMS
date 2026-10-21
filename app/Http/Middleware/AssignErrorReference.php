<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\ErrorReference;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class AssignErrorReference
{
    public function handle(Request $request, Closure $next): Response
    {
        $reference = ErrorReference::current();

        $response = $next($request);
        $response->headers->set('X-Error-Reference', $reference);

        return $response;
    }
}
