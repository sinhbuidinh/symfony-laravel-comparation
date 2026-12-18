<?php

namespace App;

use DateTimeImmutable;
use DomainException;
use InvalidArgumentException;
use PDOException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use UnexpectedValueException;

final class BookingController
{
    public function __construct(private BookingRepository $repository) {}

    private function number(mixed $value, int $max = PHP_INT_MAX): int
    {
        if ((! is_string($value) && ! is_int($value)) || ! filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => $max]])) {
            throw new InvalidArgumentException('Expected a positive integer within range.');
        }

        return (int) $value;
    }

    private function interval(array $data): array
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
        if ($times[0] >= $times[1]) {
            throw new InvalidArgumentException('starts_at must precede ends_at.');
        }

        return $times;
    }

    public function bookings(Request $request, ?string $id = null): JsonResponse
    {
        return $this->respond(function () use ($request, $id) {
            if ($request->isMethod(Request::METHOD_POST)) {
                return $this->change($request, BookingAction::Create);
            }
            if ($id !== null) {
                return $this->find($id)->values;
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

            return $this->repository->search($filters, $this->number($filters['page'] ?? 1, Pagination::MAX_PAGE), $this->number($filters['per_page'] ?? Pagination::DEFAULT_SIZE, Pagination::MAX_SIZE));
        }, $request->isMethod(Request::METHOD_POST) ? JsonResponse::HTTP_CREATED : JsonResponse::HTTP_OK);
    }

    private function find(string $id): Booking
    {
        return $this->repository->get((string) $this->number($id)) ?? throw new UnexpectedValueException('Booking not found.');
    }

    public function availability(Request $request, string $id): JsonResponse
    {
        return $this->respond(fn () => ['available' => $this->repository->isAvailable((string) $this->number($id), ...$this->interval($request->query->all()))]);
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
        if (! is_string($reason) || trim($reason) === '' || str_contains($reason, "\0")) {
            throw new InvalidArgumentException('A reason is required.');
        }

        return $this->repository->transaction(function () use ($action, $id, $data, $reason, $request) {
            if ($id === null) {
                $booking = new Booking([
                    'customer_id' => $this->number($data['customer_id'] ?? null),
                    'vehicle_id' => $this->number($data['vehicle_id'] ?? null),
                    'service_id' => $this->number($data['service_id'] ?? null),
                    'mechanic_id' => isset($data['mechanic_id']) ? $this->number($data['mechanic_id']) : null,
                    'status' => BookingStatus::Active->value,
                ]);
                $before = null;
            } else {
                $booking = $this->find($id);
                $before = $booking->values;
                if ($before['status'] !== BookingStatus::Active->value) {
                    throw new DomainException('Booking already cancelled.');
                }
            }
            if ($action === BookingAction::Cancel) {
                $booking->values['status'] = BookingStatus::Cancelled->value;
            } else {
                [$start,$end] = $this->interval($data);
                if (isset($booking->values['mechanic_id'])) {
                    $this->repository->requireMechanic((string) $booking->values['mechanic_id']);
                }
                // The exclusion constraint checks availability atomically, including on UPDATE.
                $booking->values['starts_at'] = $start->format('Y-m-d H:i:s.uP');
                $booking->values['ends_at'] = $end->format('Y-m-d H:i:s.uP');
            }
            $actor = $request->attributes->get(Staff::REQUEST_ATTRIBUTE)['id'];
            $this->repository->save($booking);
            $this->repository->record($before, $booking->values, $actor, trim($reason));

            return $booking->values;
        });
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
        } catch (PDOException $e) {
            if (! in_array($e->getCode(), [SqlState::ExclusionViolation->value, SqlState::Deadlock->value, SqlState::ForeignKeyViolation->value], true)) {
                throw $e;
            }

            return ApiError::Conflict->response('Booking conflicts with current schedule or references.');
        }
    }
}
