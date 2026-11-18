<?php

namespace App\Http\Middleware;

use App\Services\MonthEndReminder;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Lazily raises the end-of-month reminder when the Lead opens any page (no cron on the host). */
class RemindLead
{
    public function __construct(private MonthEndReminder $reminder) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->isLead() && $request->isMethod('GET')) {
            $this->reminder->maybeNotify($request->user());
        }

        return $next($request);
    }
}
