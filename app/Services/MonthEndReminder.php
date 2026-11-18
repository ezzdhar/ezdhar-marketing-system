<?php

namespace App\Services;

use App\Models\Client;
use App\Models\User;

/** 5 days before the month ends, reminds the Lead that next month's plans will repeat unless changed. */
class MonthEndReminder
{
    public const DAYS_BEFORE = 5;

    public function __construct(private Notifier $notifier) {}

    public function isDue(): bool
    {
        $today = PlanScheduler::today();

        return $today->daysInMonth - $today->day < self::DAYS_BEFORE;
    }

    public function daysLeft(): int
    {
        $today = PlanScheduler::today();

        return $today->daysInMonth - $today->day + 1;
    }

    public function maybeNotify(User $lead): void
    {
        if (! $lead->isLead() || ! $this->isDue() || ! Client::active()->exists()) {
            return;
        }

        $next = PlanScheduler::currentMonth()->addMonth();

        $this->notifier->send(
            $lead,
            'month_end',
            'فاضل '.$this->daysLeft().' أيام على آخر الشهر. لو عايز تغيّر خطة أي عميل لشهر '.$next->translatedFormat('F').' غيّرها دلوقتي، وإلا هتفضل زي ما هي.',
            route('clients.index'),
            'month_end:'.$next->format('Y-m'),
        );
    }
}
