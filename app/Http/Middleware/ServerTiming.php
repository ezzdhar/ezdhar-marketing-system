<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adds a Server-Timing header (app time, database time and query count), visible in the
 * browser's network panel. Lets us tell server time from network time on the shared host.
 */
class ServerTiming
{
    public function handle(Request $request, Closure $next): Response
    {
        $start = defined('LARAVEL_START') ? LARAVEL_START : microtime(true);
        $queries = 0;
        $dbMs = 0.0;
        Event::listen(QueryExecuted::class, function (QueryExecuted $e) use (&$queries, &$dbMs) {
            $queries++;
            $dbMs += $e->time;
        });

        $response = $next($request);

        $appMs = (microtime(true) - $start) * 1000;
        $response->headers->set('Server-Timing', sprintf(
            'app;dur=%.1f, db;dur=%.1f;desc="%d queries"',
            $appMs, $dbMs, $queries,
        ));

        return $response;
    }
}
