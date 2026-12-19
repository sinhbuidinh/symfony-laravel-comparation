<?php

namespace App\Notification\Domain\Enum;

enum EventType: string
{
    case BookingCreated = 'BookingCreated';
    case BookingCancelled = 'BookingCancelled';
    case AppointmentReminder = 'AppointmentReminder';
    case WorkOrderCreated = 'WorkOrderCreated';
    case WorkOrderSubmittedForApproval = 'WorkOrderSubmittedForApproval';
    case WorkOrderApproved = 'WorkOrderApproved';
    case WorkOrderStarted = 'WorkOrderStarted';
    case WorkOrderCompleted = 'WorkOrderCompleted';
    case PaymentRecorded = 'PaymentRecorded';
}
