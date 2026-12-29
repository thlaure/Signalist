<?php

declare(strict_types=1);

namespace App\Infrastructure\Scheduler;

use App\Domain\Billing\Message\DispatchBillingJobsMessage;
use App\Domain\Connection\Message\DispatchConnectionJobsMessage;
use App\Domain\Digest\Message\DispatchWeeklyDigestsMessage;
use App\Domain\Newsletter\Message\DispatchNewsletterSchedulesMessage;
use App\Domain\Privacy\Message\ApplyRetentionMessage;
use App\Domain\Support\Message\SyncTicketsMessage;
use Symfony\Component\Console\Messenger\RunCommandMessage;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;

#[AsSchedule('signalist')]
final class SignalistSchedule implements ScheduleProviderInterface
{
    private ?Schedule $schedule = null;

    public function __construct(private readonly bool $mvpEnabled = true)
    {
    }

    public function getSchedule(): Schedule
    {
        if ($this->mvpEnabled) {
            return $this->schedule ??= new Schedule()->with(RecurringMessage::every('1 minute', new DispatchWeeklyDigestsMessage()), RecurringMessage::every('1 minute', new DispatchBillingJobsMessage()), RecurringMessage::every('1 day', new ApplyRetentionMessage()), RecurringMessage::every('10 minutes', new SyncTicketsMessage()), RecurringMessage::every('1 day', new RunCommandMessage('cache:pool:prune')));
        }

        return $this->schedule ??= new Schedule()->with(RecurringMessage::every('1 minute', new DispatchNewsletterSchedulesMessage()), RecurringMessage::every('1 minute', new DispatchBillingJobsMessage()), RecurringMessage::every('1 minute', new DispatchConnectionJobsMessage()), RecurringMessage::every('1 day', new ApplyRetentionMessage()));
    }
}
