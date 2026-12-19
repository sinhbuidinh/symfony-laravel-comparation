<?php

namespace App\Booking\Presentation\Http;

use App\Booking\Application\BookingCommands;
use App\Booking\Application\BookingQuery;
use App\Booking\Domain\BookingInterval;
use App\Booking\Domain\BookingReason;
use App\Booking\Domain\Enum\BookingAction;
use App\Booking\Domain\Enum\BookingStatus;
use App\Identity\Presentation\Http\StaffContext;
use App\Shared\Application\Pagination;
use App\Shared\Presentation\ApiError;
use DateTimeImmutable;
use DomainException;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use UnexpectedValueException;

final class BookingController
{
    public function __construct(private BookingCommands $commands, private BookingQuery $query) {}

    private function number(mixed $value, int $max = PHP_INT_MAX): int
    {
        if ((! is_string($value) && ! is_int($value)) || ! filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => $max]])) {
            throw new InvalidArgumentException('Expected a positive integer within range.');
        }

        return (int) $value;
    }

    private function interval(array $data): BookingInterval
    {
        $times = [];
        foreach (['starts_at', 'ends_at'] as $key) {
            $value = $data[$key] ?? null;
            if (! is_string($value) || ! preg_match('/^(?!0000)\d{4}-\d\d-\d\dT(?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d(?:\.\d{1,6})?(?:Z|[+-](?:[01]\d|2[0-3]):[0-5]\d)$/D', $value)
                || ! checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) $value)) {
                throw new InvalidArgumentException("Invalid $key. Include seconds and timezone.");
            }
            $times[] = new DateTimeImmutable($value);
        }

        return new BookingInterval(...$times);
    }

    public function bookings(Request $request, ?string $id = null): JsonResponse
    {
        return $this->respond(function () use ($request, $id) {
            if ($request->isMethod(Request::METHOD_POST)) {
                return $this->change($request, BookingAction::Create);
            }
            if ($id !== null) {
                return $this->query->find($this->number($id));
            }
            $filters = $request->query->all();
            foreach (['customer_id', 'mechanic_id'] as $key) {
                if (isset($filters[$key])) {
                    $filters[$key] = $this->number($filters[$key]);
                }
            }
            $date = $filters['date'] ?? null;
            if (! in_array($filters['status'] ?? BookingStatus::Active->value, array_column(BookingStatus::cases(), 'value'), true)
                || ($date !== null && (! is_string($date) || ! preg_match('/^(\d{4})-(\d\d)-(\d\d)$/D', $date, $parts) || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])))) {
                throw new InvalidArgumentException('Invalid status or date.');
            }

            return $this->query->search($filters, $this->number($filters['page'] ?? 1, Pagination::MAX_PAGE), $this->number($filters['per_page'] ?? Pagination::DEFAULT_SIZE, Pagination::MAX_SIZE));
        }, $request->isMethod(Request::METHOD_POST) ? JsonResponse::HTTP_CREATED : JsonResponse::HTTP_OK);
    }

    public function availability(Request $request, string $id): JsonResponse
    {
        return $this->respond(fn () => ['available' => $this->query->available($this->number($id), $this->interval($request->query->all()))]);
    }

    public function cancel(Request $request, string $id): JsonResponse
    {
        return $this->respond(fn () => $this->change($request, BookingAction::Cancel, $id));
    }

    public function reschedule(Request $request, string $id): JsonResponse
    {
        return $this->respond(fn () => $this->change($request, BookingAction::Reschedule, $id));
    }

    private function change(Request $request, BookingAction $action, ?string $id = null): array
    {
        $body = json_decode($request->getContent());
        if (! is_object($body)) {
            throw new InvalidArgumentException('Expected a JSON object.');
        }
        $data = (array) $body;
        $reason = $data['reason'] ?? ($action === BookingAction::Cancel ? '' : $action->value);
        if (! is_string($reason)) {
            throw new InvalidArgumentException('A reason is required.');
        }

        $reason = new BookingReason($reason);
        $actor = $request->attributes->get(StaffContext::REQUEST_ATTRIBUTE)['id'];

        return match ($action) {
            BookingAction::Create => $this->commands->create(
                $this->number($data['customer_id'] ?? null),
                $this->number($data['vehicle_id'] ?? null),
                $this->number($data['service_id'] ?? null),
                isset($data['mechanic_id']) ? $this->number($data['mechanic_id']) : null,
                $this->interval($data), $actor, $reason,
            ),
            BookingAction::Cancel => $this->commands->cancel($this->number($id), $actor, $reason),
            BookingAction::Reschedule => $this->commands->reschedule($this->number($id), $actor, $reason, fn () => $this->interval($data)),
        };
    }

    private function respond(callable $work, int $status = JsonResponse::HTTP_OK): JsonResponse
    {
        try {
            return new JsonResponse($work(), $status);
        } catch (InvalidArgumentException $e) {
            return ApiError::ValidationError->response($e->getMessage());
        } catch (UnexpectedValueException $e) {
            return ApiError::NotFound->response($e->getMessage());
        } catch (DomainException $e) {
            return ApiError::Conflict->response($e->getMessage());
        }
    }
}
