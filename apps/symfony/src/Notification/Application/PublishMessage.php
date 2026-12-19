<?php

namespace App\Notification\Application;

use App\Notification\Domain\Enum\EventType;
use RuntimeException;

final class PublishMessage
{
    public function __construct(private Outbox $outbox, private ProcessMessage $processor) {}

    public function publish(): bool
    {
        return $this->processor->run(true, function (array $event, EventType $type) {
            if ($this->outbox->queued($event['event_id'])) {
                return true;
            }
            $payload = json_decode($event['payload'], true, flags: JSON_THROW_ON_ERROR);
            $id = $payload['work_order_id'] ?? $payload['id'] ?? null;
            $subject = match ($type) {
                EventType::BookingCreated => 'Booking confirmed',
                EventType::BookingCancelled => 'Booking cancelled',
                EventType::AppointmentReminder => 'Appointment reminder',
                EventType::WorkOrderSubmittedForApproval => 'Work order awaiting your approval',
                EventType::WorkOrderCompleted => 'Work order completed',
                EventType::PaymentRecorded => 'Invoice payment received',
                EventType::WorkOrderCreated,EventType::WorkOrderStarted,EventType::WorkOrderApproved => null,
            };
            if ($subject === null) {
                return false;
            }
            if (! $id || ($type === EventType::PaymentRecorded && ! isset($payload['invoice_ref'], $payload['paid_at']))) {
                throw new RuntimeException('Incomplete notification payload');
            }
            $body = "$subject #$id.";
            if (isset($payload['starts_at'])) {
                $body .= ' Appointment time: '.$payload['starts_at'];
            }
            if ($type === EventType::PaymentRecorded) {
                $body .= ' Invoice: '.$payload['invoice_ref'].'. Paid at '.$payload['paid_at'];
            }
            $this->outbox->enqueue($event['event_id'], $this->outbox->recipient($payload), $subject, $body);

            return true;
        });
    }
}
