<?php

namespace App;

use Symfony\Component\HttpFoundation\Request;

final class WorkshopPolicy
{
    public function access(Staff $staff, Request $request): bool
    {
        $user = $staff->profile;
        $request->attributes->set(Staff::REQUEST_ATTRIBUTE, $user);
        $action = ApiAction::tryFrom($request->attributes->get('_controller'));
        if (! $action) {
            return false;
        }

        return match ($staff->role) {
            StaffRole::Admin => true,
            StaffRole::Manager => $action !== ApiAction::Register,
            StaffRole::Receptionist => match ($action) {
                ApiAction::CurrentUser, ApiAction::Logout,
                ApiAction::Customers, ApiAction::Customer, ApiAction::Vehicles, ApiAction::Vehicle,
                ApiAction::Bookings, ApiAction::CancelBooking, ApiAction::RescheduleBooking, ApiAction::MechanicAvailability,
                ApiAction::GenerateInvoice, ApiAction::ViewInvoice, ApiAction::StockBalance, ApiAction::StockLedger,
                ApiAction::WorkOrders, ApiAction::ViewOrder, ApiAction::OrderHistory, ApiAction::AssignMechanic => true,
                ApiAction::TransitionOrder => $this->target($request) === WorkOrderStatus::Cancelled,
                default => false,
            },
            StaffRole::Mechanic => match ($action) {
                ApiAction::CurrentUser, ApiAction::Logout => true,
                ApiAction::WorkOrders => $request->isMethodSafe(),
                ApiAction::ViewOrder, ApiAction::OrderHistory => $this->assigned($request, $user['mechanic_id']),
                ApiAction::TransitionOrder => $this->assigned($request, $user['mechanic_id']) && in_array($this->target($request), [
                    WorkOrderStatus::Inspecting, WorkOrderStatus::WaitingForApproval,
                    WorkOrderStatus::InProgress, WorkOrderStatus::OnHold,
                    WorkOrderStatus::WaitingForPayment, WorkOrderStatus::Completed,
                ], true),
                default => false,
            },
        };
    }

    private function assigned(Request $request, int $mechanic): bool
    {
        $id = $request->attributes->get('id');
        try {
            $order = (new WorkOrderRepository)->get(WorkOrderWorkflow::number($id));

            return $order['mechanic_id'] === $mechanic;
        } catch (\InvalidArgumentException|\UnexpectedValueException) {
            return false;
        }
    }

    private function target(Request $request): ?WorkOrderStatus
    {
        $status = json_decode($request->getContent())->status ?? null;

        return is_string($status) ? WorkOrderStatus::tryFrom(trim($status)) : null;
    }
}
