<?php

namespace App\Notification\Application;

use App\Notification\Domain\Enum\EventType;
use RuntimeException;
use Throwable;

final class ProcessMessage
{
    public function __construct(private Outbox $outbox) {}

    private const MAX_ATTEMPTS = 5;

    private const INITIAL_BACKOFF_SECONDS = 5;

    public function run(bool $publish, callable $handle): bool
    {
        $event = $this->outbox->claim($publish);
        if (! $event) {
            return false;
        }
        try {
            if ($event['attempts'] > self::MAX_ATTEMPTS) {
                throw new RuntimeException('Lease expired on final attempt');
            }
            $type = EventType::tryFrom($event['event_type']) ?? throw new RuntimeException('Unknown event');
            $queued = $handle($event, $type);
        } catch (Throwable $error) {
            $this->outbox->fail($event, $error->getMessage(), $event['attempts'] >= self::MAX_ATTEMPTS,
                self::INITIAL_BACKOFF_SECONDS * (2 ** ($event['attempts'] - 1)));

            return true;
        }
        $this->outbox->complete($event, $queued);

        return true;
    }
}
