<?php

namespace App\Notification\Application;

use App\Notification\Domain\Enum\EventType;
use RuntimeException;

final class ConsumeMessage
{
    public function __construct(private Outbox $outbox, private ProcessMessage $processor) {}

    public function consume(callable $send): bool
    {
        return $this->processor->run(false, function (array $event, EventType $type) use ($send) {
            $message = $this->outbox->queued($event['event_id'])
                ?? throw new RuntimeException('Missing queued email');
            $payload = json_decode($event['payload'], true, flags: JSON_THROW_ON_ERROR);
            if ($type === EventType::AppointmentReminder && ! $this->outbox->reminderDue($payload)) {
                return false;
            }
            $send($message);

            return false;
        });
    }
}
