<?php

namespace App\Booking\Infrastructure\Persistence;

use App\Booking\Application\AvailabilityCheckerInterface;
use App\Booking\Application\BookingRepositoryInterface;
use App\Booking\Domain\Booking;
use App\Booking\Domain\Enum\BookingStatus;
use App\Notification\Domain\Enum\EventType;
use App\Shared\Infrastructure\SqlState;
use App\Workshop\Infrastructure\Persistence\ProfileLookup;
use DateTimeImmutable;
use DomainException;
use InvalidArgumentException;
use PDO;
use PDOException;
use Throwable;

final class BookingRepository implements AvailabilityCheckerInterface, BookingRepositoryInterface
{
    private PDO $db;

    public function __construct()
    {
        $this->db = new PDO('pgsql:host='.getenv('DB_HOST').';dbname='.getenv('DB_DATABASE'), getenv('DB_USERNAME'), getenv('DB_PASSWORD'));
    }

    private function rows(string $sql, array $params): array
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($params);

        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $index => $row) {
            if (isset($row['starts_at'])) {
                foreach (['starts_at', 'ends_at'] as $key) {
                    $rows[$index][$key] = (new DateTimeImmutable($row[$key]))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');
                }
            }
        }

        return $rows;
    }

    public function transaction(callable $work): array
    {
        $this->db->beginTransaction();
        try {
            $result = $work();
            $this->db->commit();

            return $result;
        } catch (Throwable $e) {
            $this->db->rollBack();
            if ($e instanceof PDOException && in_array($e->getCode(), [SqlState::ExclusionViolation->value, SqlState::Deadlock->value, SqlState::ForeignKeyViolation->value], true)) {
                throw new DomainException('Booking conflicts with current schedule or references.', 0, $e);
            }
            throw $e;
        }
    }

    public function get(string $id): ?array
    {
        $lock = $this->db->inTransaction() ? ' FOR UPDATE' : '';
        $row = $this->rows('SELECT * FROM bookings WHERE id = ?'.$lock, [$id])[0] ?? null;

        return $row;
    }

    public function save(Booking $booking): array
    {
        $data = [
            'customer_id' => $booking->customerId,
            'vehicle_id' => $booking->vehicleId,
            'service_id' => $booking->serviceId,
            'mechanic_id' => $booking->mechanicId,
            'starts_at' => $booking->interval->start->format('Y-m-d H:i:s.uP'),
            'ends_at' => $booking->interval->end->format('Y-m-d H:i:s.uP'),
            'status' => $booking->status->value,
        ];
        if ($booking->id !== null) {
            return $this->rows('UPDATE bookings SET starts_at=?, ends_at=?, status=? WHERE id=? RETURNING *',
                [$data['starts_at'], $data['ends_at'], $data['status'], $booking->id])[0];
        }

        return $this->rows('INSERT INTO bookings (customer_id,vehicle_id,service_id,mechanic_id,starts_at,ends_at,status)
            VALUES (:customer_id,:vehicle_id,:service_id,:mechanic_id,:starts_at,:ends_at,:status) RETURNING *', $data)[0];
    }

    public function ownsVehicle(int $customer, int $vehicle): bool
    {
        return ProfileLookup::ownsVehicle($this->db, $customer, $vehicle);
    }

    public function activeService(int $service): bool
    {
        return (bool) $this->rows('SELECT id FROM services WHERE id=? AND active FOR SHARE', [$service]);
    }

    public function requireMechanic(string $id): void
    {
        if (! ProfileLookup::activeMechanic($this->db, $id)) {
            throw new InvalidArgumentException('Unknown or inactive mechanic.');
        }
    }

    public function isAvailable(string $mechanicId, DateTimeImmutable $startsAt, DateTimeImmutable $endsAt): bool
    {
        $this->requireMechanic($mechanicId);

        return ! $this->rows("SELECT id FROM bookings WHERE mechanic_id=? AND status=?
            AND tstzrange(starts_at,ends_at,'[)') && tstzrange(?,?,'[)') LIMIT 1",
            [$mechanicId, BookingStatus::Active->value, $startsAt->format('Y-m-d H:i:s.uP'), $endsAt->format('Y-m-d H:i:s.uP')]);
    }

    public function record(?array $before, array $after, int $actor, string $reason): void
    {
        $payload = json_encode($after, JSON_THROW_ON_ERROR);
        $this->rows('INSERT INTO booking_histories (booking_id, actor_id, reason, old_status, new_status, before_values, after_values)
            VALUES (?,?,?,?,?,?,?)', [$after['id'], $actor, $reason, $before['status'] ?? null, $after['status'],
            $before ? json_encode($before, JSON_THROW_ON_ERROR) : null, $payload]);
        if (! $before || $after['status'] === BookingStatus::Cancelled->value) {
            $this->rows('INSERT INTO outbox_messages (event_type,payload) VALUES (?,?)',
                [($before ? EventType::BookingCancelled : EventType::BookingCreated)->value, $payload]);
        }
    }

    public function search(array $filters, int $page, int $size): array
    {
        $where = ' WHERE true';
        $params = [];
        foreach (['customer_id', 'mechanic_id', 'status'] as $key) {
            if (isset($filters[$key])) {
                $where .= " AND $key = ?";
                $params[] = $filters[$key];
            }
        }
        if (isset($filters['date'])) {
            $where .= " AND (starts_at AT TIME ZONE 'UTC')::date = ?";
            $params[] = $filters['date'];
        }
        $total = $this->rows('SELECT count(*) AS total FROM bookings'.$where, $params)[0]['total'];
        $data = $this->rows('SELECT * FROM bookings'.$where.' ORDER BY starts_at,id LIMIT ? OFFSET ?', [...$params, $size, ($page - 1) * $size]);

        return ['data' => $data, 'meta' => ['page' => $page, 'per_page' => $size, 'total' => $total]];
    }
}
