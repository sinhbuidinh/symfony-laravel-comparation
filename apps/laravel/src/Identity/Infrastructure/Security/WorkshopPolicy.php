<?php

namespace App\Identity\Infrastructure\Security;

use App\Bootstrap\Http\ApiAction;
use App\Identity\Domain\Enum\StaffRole;
use App\Identity\Presentation\Http\StaffContext;
use App\Shared\Domain\Input;
use App\WorkOrder\Application\WorkOrderAccess;
use App\WorkOrder\Application\WorkOrderQuery;
use App\WorkOrder\Domain\Enum\WorkOrderStatus;
use Illuminate\Http\Request;

final class WorkshopPolicy
{
    public const ACCESS = 'access';

    public function __construct(private WorkOrderQuery $orders) {}

    public function access(Staff $staff, Request $request): bool
    {
        $user = $staff->identity->profile();
        $request->attributes->set(StaffContext::REQUEST_ATTRIBUTE, $user);
        $action = ApiAction::tryFrom($request->route()->getActionName());
        if (! $action) {
            return false;
        }

        return match ($staff->identity->role) {
            StaffRole::Admin => true,
            StaffRole::Manager => $action !== ApiAction::Register,
            StaffRole::Receptionist => match ($action) {
                ApiAction::CurrentUser, ApiAction::Logout,
                ApiAction::Customers, ApiAction::Customer, ApiAction::Vehicles, ApiAction::Vehicle,
                ApiAction::Bookings, ApiAction::CancelBooking, ApiAction::RescheduleBooking, ApiAction::MechanicAvailability,
                ApiAction::GenerateInvoice, ApiAction::ViewInvoice, ApiAction::StockBalance, ApiAction::StockLedger,
                ApiAction::WorkOrders, ApiAction::ViewOrder, ApiAction::OrderHistory, ApiAction::AssignMechanic => true,
                ApiAction::TransitionOrder => WorkOrderAccess::canTransition($staff->identity->role, $this->target($request)),
                default => false,
            },
            StaffRole::Mechanic => match ($action) {
                ApiAction::CurrentUser, ApiAction::Logout => true,
                ApiAction::WorkOrders => $request->isMethodSafe(),
                ApiAction::ViewOrder, ApiAction::OrderHistory => $this->assigned($request, $user['mechanic_id']),
                ApiAction::TransitionOrder => $this->assigned($request, $user['mechanic_id']) && WorkOrderAccess::canTransition($staff->identity->role, $this->target($request)),
                default => false,
            },
        };
    }

    private function assigned(Request $request, int $mechanic): bool
    {
        $id = $request->route('id');
        try {
            $this->orders->detail(Input::number($id), $mechanic);

            return true;
        } catch (\DomainException|\InvalidArgumentException|\UnexpectedValueException) {
            return false;
        }
    }

    private function target(Request $request): ?WorkOrderStatus
    {
        $status = json_decode($request->getContent())->status ?? null;

        return is_string($status) ? WorkOrderStatus::tryFrom(trim($status)) : null;
    }
}
