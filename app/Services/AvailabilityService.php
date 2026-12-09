<?php

declare(strict_types=1);

namespace Vroum\Services;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PDO;

final class AvailabilityService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function isAvailable(
        int $carId,
        string $startDate,
        string $endDate,
        ?int $ignoreOrderId = null
    ): bool {
        $this->validateCarId($carId);
        $this->validateDateRange($startDate, $endDate);

        $statement = $this->pdo->prepare(
            'SELECT 1
             FROM product p
             WHERE p.id = :car_id
               AND p.status = \'disponible\'
               AND p.supprime_le IS NULL
               AND NOT EXISTS (
                   SELECT 1
                   FROM order_line ol
                   JOIN "order" o ON o.id = ol.order_id
                   WHERE ol.product_id = p.id
                     AND ol.released_at IS NULL
                     AND o.supprime_le IS NULL
                     AND o.status IN (\'en_attente\', \'confirmee\', \'en_cours\')
                     AND (
                         o.status IN (\'confirmee\', \'en_cours\')
                         OR (:start_date < o.return_date AND :end_date > o.pickup_date)
                     )
                     AND o.id <> COALESCE(:ignore_order_id, 0)
               )'
        );
        $statement->bindValue(':car_id', $carId, PDO::PARAM_INT);
        $statement->bindValue(':start_date', $startDate);
        $statement->bindValue(':end_date', $endDate);
        $statement->bindValue(
            ':ignore_order_id',
            $ignoreOrderId,
            $ignoreOrderId === null ? PDO::PARAM_NULL : PDO::PARAM_INT
        );
        $statement->execute();

        return $statement->fetchColumn() !== false;
    }

    public function isAvailableToday(int $carId): bool
    {
        $today = $this->today();

        return $this->isAvailable(
            $carId,
            $today->format('Y-m-d'),
            $today->modify('+1 day')->format('Y-m-d')
        );
    }

    public function getNextAvailableDate(int $carId): ?string
    {
        $this->validateCarId($carId);
        $today = $this->today();
        $todayString = $today->format('Y-m-d');
        if ($this->isAvailable($carId, $todayString, $today->modify('+1 day')->format('Y-m-d'))) {
            return null;
        }

        return $this->findNextAvailableDate($carId, $todayString);
    }

    public function getAvailabilityMessage(int $carId): string
    {
        if ($this->isAvailableToday($carId)) {
            return "Disponible aujourd'hui";
        }

        $nextAvailableDate = $this->findNextAvailableDate(
            $carId,
            $this->today()->format('Y-m-d')
        );
        if ($nextAvailableDate === null) {
            return 'Indisponible';
        }

        $date = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $nextAvailableDate,
            new DateTimeZone('UTC')
        );
        if ($date === false) {
            throw new \RuntimeException('La date de retour enregistrée est invalide.');
        }

        return 'Disponible à partir du ' . $date->format('d/m/Y');
    }

    private function findNextAvailableDate(int $carId, string $today): ?string
    {
        $product = $this->pdo->prepare(
            'SELECT status
             FROM product
             WHERE id = :car_id AND supprime_le IS NULL'
        );
        $product->execute([':car_id' => $carId]);
        if ($product->fetchColumn() !== 'disponible') {
            return null;
        }

        $globallyReserved = $this->pdo->prepare(
            'SELECT 1
             FROM order_line ol
             JOIN "order" o ON o.id = ol.order_id
             WHERE ol.product_id = :car_id
               AND ol.released_at IS NULL
               AND o.supprime_le IS NULL
               AND o.status IN (\'confirmee\', \'en_cours\')
             LIMIT 1'
        );
        $globallyReserved->execute([':car_id' => $carId]);
        if ($globallyReserved->fetchColumn() !== false) {
            return null;
        }

        $reservations = $this->pdo->prepare(
            'SELECT o.pickup_date, o.return_date
             FROM order_line ol
             JOIN "order" o ON o.id = ol.order_id
             WHERE ol.product_id = :car_id
               AND ol.released_at IS NULL
               AND o.supprime_le IS NULL
               AND o.status = \'en_attente\'
               AND o.return_date > :today
             ORDER BY o.pickup_date, o.return_date'
        );
        $reservations->execute([':car_id' => $carId, ':today' => $today]);

        $availableFrom = $today;
        foreach ($reservations->fetchAll(PDO::FETCH_ASSOC) as $reservation) {
            if ($reservation['pickup_date'] > $availableFrom) {
                break;
            }
            if ($reservation['return_date'] > $availableFrom) {
                $availableFrom = $reservation['return_date'];
            }
        }

        return $availableFrom === $today ? null : $availableFrom;
    }

    private function validateCarId(int $carId): void
    {
        if ($carId < 1) {
            throw new InvalidArgumentException('L’identifiant du véhicule doit être positif.');
        }
    }

    private function validateDateRange(string $startDate, string $endDate): void
    {
        if (!$this->isIsoDate($startDate) || !$this->isIsoDate($endDate) || $startDate >= $endDate) {
            throw new InvalidArgumentException('La période de disponibilité est invalide.');
        }
    }

    private function isIsoDate(string $value): bool
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC'));

        return $date !== false && $date->format('Y-m-d') === $value;
    }

    private function today(): DateTimeImmutable
    {
        return new DateTimeImmutable('today', new DateTimeZone('UTC'));
    }
}
