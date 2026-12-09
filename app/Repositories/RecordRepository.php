<?php

declare(strict_types=1);

namespace Vroum\Repositories;

use PDO;
use PDOException;
use RuntimeException;
use Vroum\Support\FieldValidationException;
use Vroum\Support\Period;
use Vroum\Support\TrashActionRefusedException;

final class RecordRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function searchCatalog(array $filters, int $page, bool $includeUnavailable): array
    {
        $where = ['p.supprime_le IS NULL'];
        $parameters = [];
        if (!$includeUnavailable) {
            $where[] = 'p.status = \'disponible\'';
        }

        if (($filters['q'] ?? '') !== '') {
            $where[] = '(p.brand LIKE :brand_query ESCAPE \'\\\' COLLATE NOCASE
                OR p.model LIKE :model_query ESCAPE \'\\\' COLLATE NOCASE)';
            $query = strtr($filters['q'], ['\\' => '\\\\', '%' => '\\%', '_' => '\\_']);
            $parameters[':brand_query'] = '%' . $query . '%';
            $parameters[':model_query'] = '%' . $query . '%';
        }
        if (($filters['category'] ?? '') !== '') {
            $where[] = 'p.category_id = :category_id';
            $parameters[':category_id'] = (int) $filters['category'];
        }
        if (($filters['transmission'] ?? '') !== '') {
            $where[] = 'p.transmission = :transmission';
            $parameters[':transmission'] = $filters['transmission'];
        }
        if (($filters['fuel'] ?? '') !== '') {
            $where[] = 'p.fuel = :fuel';
            $parameters[':fuel'] = $filters['fuel'];
        }
        if (($filters['seats'] ?? '') !== '') {
            $where[] = 'p.seats >= :seats';
            $parameters[':seats'] = (int) $filters['seats'];
        }
        if (($filters['max_budget_cents'] ?? '') !== '') {
            if (($filters['rental_days'] ?? 0) > 0) {
                $where[] = 'p.price_per_day * :budget_days <= :max_budget_cents';
                $parameters[':budget_days'] = (int) $filters['rental_days'];
            } else {
                $where[] = 'p.price_per_day <= :max_budget_cents';
            }
            $parameters[':max_budget_cents'] = (int) $filters['max_budget_cents'];
        }

        $today = new \DateTimeImmutable('today', new \DateTimeZone('UTC'));
        $periodStart = !empty($filters['pickup_date'])
            ? $filters['pickup_date']
            : $today->format('Y-m-d');
        $periodEnd = !empty($filters['return_date'])
            ? $filters['return_date']
            : $today->modify('+1 day')->format('Y-m-d');
        if (!empty($filters['available_only'])) {
            $where[] = 'p.status = \'disponible\' AND NOT EXISTS (
                SELECT 1
                FROM order_line ol
                JOIN "order" o ON o.id = ol.order_id
                WHERE ol.product_id = p.id
                  AND ol.released_at IS NULL
                  AND o.supprime_le IS NULL
                  AND o.status IN (\'en_attente\', \'confirmee\', \'en_cours\')
                  AND (
                      o.status IN (\'confirmee\', \'en_cours\')
                      OR (:filter_start < o.return_date AND :filter_end > o.pickup_date)
                  )
            )';
            $parameters[':filter_start'] = $periodStart;
            $parameters[':filter_end'] = $periodEnd;
        }

        $whereSql = implode(' AND ', $where);
        $count = $this->pdo->prepare(
            'SELECT COUNT(*) FROM product p WHERE ' . $whereSql
        );
        $count->execute($parameters);
        $total = (int) $count->fetchColumn();

        $sort = match ($filters['sort'] ?? 'name') {
            'price_asc' => 'p.price_per_day ASC, p.id DESC',
            'price_desc' => 'p.price_per_day DESC, p.id DESC',
            'name' => 'p.brand COLLATE NOCASE ASC, p.model COLLATE NOCASE ASC, p.id DESC',
            default => 'p.brand COLLATE NOCASE ASC, p.model COLLATE NOCASE ASC, p.id DESC',
        };
        $pageSize = 12;
        $pages = max(1, (int) ceil($total / $pageSize));
        $page = max(1, min($pages, $page));
        $offset = ($page - 1) * $pageSize;

        $statement = $this->pdo->prepare(
            'SELECT p.id, p.category_id, cat.name AS category_name, p.brand, p.model,
                    p.year, p.seats, p.transmission, p.fuel, p.doors, p.luggage,
                    p.air_conditioning, p.price_per_day, p.deposit_amount, p.image_path,
                    p.status, p.plate_number, p.description, p.created_at,
                    CASE WHEN p.status = \'disponible\' AND NOT EXISTS (
                        SELECT 1
                        FROM order_line availability_line
                        JOIN "order" availability_order ON availability_order.id = availability_line.order_id
                        WHERE availability_line.product_id = p.id
                          AND availability_line.released_at IS NULL
                          AND availability_order.supprime_le IS NULL
                          AND availability_order.status IN (\'en_attente\', \'confirmee\', \'en_cours\')
                          AND (
                              availability_order.status IN (\'confirmee\', \'en_cours\')
                              OR (
                                  :availability_start < availability_order.return_date
                                  AND :availability_end > availability_order.pickup_date
                              )
                          )
                    ) THEN 1 ELSE 0 END AS is_available_period
             FROM product p
             JOIN category cat ON cat.id = p.category_id
             WHERE ' . $whereSql . '
             ORDER BY ' . $sort . '
             LIMIT :limit OFFSET :offset'
        );
        foreach ($parameters as $key => $value) {
            $statement->bindValue($key, $value);
        }
        $statement->bindValue(':availability_start', $periodStart);
        $statement->bindValue(':availability_end', $periodEnd);
        $statement->bindValue(':limit', $pageSize, PDO::PARAM_INT);
        $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
        $statement->execute();

        return [
            'products' => $statement->fetchAll(),
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
        ];
    }

    public function listRecords(
        string $entity,
        array $filters = [],
        ?int $ownerId = null,
        bool $trashOnly = false,
        int $page = 1,
        int $pageSize = 25
    ): array {
        $config = $this->queryConfig($entity);
        if ($entity === 'orders') {
            $orderFilters = $this->orderFilters($filters, $ownerId, $trashOnly);
            $where = $orderFilters['where'];
            $parameters = $orderFilters['parameters'];
        } else {
            $where = [$trashOnly ? $config['deleted'] . ' IS NOT NULL' : $config['deleted'] . ' IS NULL'];
            $parameters = [];
            if ($ownerId !== null && $entity === 'customers') {
                $where[] = $config['owner'] . ' = :owner_id';
                $parameters[':owner_id'] = $ownerId;
            }

<<<<<<< HEAD
        if ($ownerId !== null && $entity === 'customers') {
            $where[] = $config['owner'] . ' = :owner_id';
            $parameters[':owner_id'] = $ownerId;
        }
        if ($entity === 'orders') {
            $this->applyOrderFilters($where, $parameters, $filters, $ownerId, $trashOnly);
        }

        $query = trim((string) ($filters['q'] ?? ''));
        if ($query !== '') {
            $searchParts = [];
            foreach ($config['search'] as $index => $column) {
                $placeholder = ':search_' . $index;
                $searchParts[] = $column . ' LIKE ' . $placeholder;
                $parameters[$placeholder] = '%' . $query . '%';
            }
            $where[] = '(' . implode(' OR ', $searchParts) . ')';
        }

=======
            $query = trim((string) ($filters['q'] ?? ''));
            if ($query !== '') {
                $searchParts = [];
                foreach ($config['search'] as $index => $column) {
                    $placeholder = ':search_' . $index;
                    $searchParts[] = $column . ' LIKE ' . $placeholder;
                    $parameters[$placeholder] = '%' . $query . '%';
                }
                $where[] = '(' . implode(' OR ', $searchParts) . ')';
            }
        }

>>>>>>> 6585b8a783a51169fc6947716e6d00ff19d397bb
        if ($entity === 'products' && in_array(
            $filters['status'] ?? '',
            ['disponible', 'maintenance', 'hors_service'],
            true
        )) {
            $where[] = 'p.status = :status';
            $parameters[':status'] = $filters['status'];
        }
        if (
            $entity === 'products'
            && filter_var($filters['category'] ?? null, FILTER_VALIDATE_INT) !== false
            && isset($filters['category'])
        ) {
            $where[] = 'p.category_id = :category_id';
            $parameters[':category_id'] = (int) $filters['category'];
        }

        $sort = is_string($filters['sort'] ?? null) ? $filters['sort'] : 'created_at';
        $sortColumn = $config['sort'][$sort] ?? $config['sort']['created_at'];
        $direction = strtolower((string) ($filters['direction'] ?? 'desc')) === 'asc' ? 'ASC' : 'DESC';
        $page = max(1, min(100000, $page));
        $pageSize = max(1, min(100, $pageSize));
        $offset = ($page - 1) * $pageSize;

        $statement = $this->pdo->prepare(
            'SELECT ' . $config['select'] . ' FROM ' . $config['from']
            . ' WHERE ' . implode(' AND ', $where)
            . ' ORDER BY ' . $sortColumn . ' ' . $direction . ', ' . $config['id'] . ' DESC'
            . ' LIMIT :limit OFFSET :offset'
        );
        foreach ($parameters as $key => $value) {
            $statement->bindValue($key, $value);
        }
        $statement->bindValue(':limit', $pageSize, PDO::PARAM_INT);
        $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchAll();
    }

    public function catalogPage(array $filters, int $page, int $pageSize = 12): array
    {
        $pageSize = max(1, min(100, $pageSize));
        $page = max(1, min(100000, $page));
        $where = ['p.supprime_le IS NULL'];
        $parameters = [];
        $query = trim((string) ($filters['q'] ?? ''));
        if ($query !== '') {
            $where[] = '(p.brand LIKE :search_brand OR p.model LIKE :search_model)';
            $parameters[':search_brand'] = '%' . $query . '%';
            $parameters[':search_model'] = '%' . $query . '%';
        }
        foreach ([
            'category' => ['column' => 'p.category_id', 'parameter' => ':category_id'],
            'seats' => ['column' => 'p.seats', 'parameter' => ':seats'],
            'transmission' => ['column' => 'p.transmission', 'parameter' => ':transmission'],
            'fuel' => ['column' => 'p.fuel', 'parameter' => ':fuel'],
            'budget_cents' => ['column' => 'p.price_per_day * :budget_days', 'parameter' => ':budget_cents'],
        ] as $key => $filter) {
            if (!array_key_exists($key, $filters)) {
                continue;
            }
            $operator = $key === 'budget_cents' ? '<=' : '=';
            $where[] = $filter['column'] . ' ' . $operator . ' ' . $filter['parameter'];
            $parameters[$filter['parameter']] = $filters[$key];
            if ($key === 'budget_cents') {
                $parameters[':budget_days'] = (int) ($filters['budget_days'] ?? 1);
            }
        }

        $availabilitySql = 'p.status = \'disponible\' AND NOT EXISTS (
            SELECT 1
            FROM order_line ol
            JOIN "order" o ON o.id = ol.order_id
            WHERE ol.product_id = p.id
              AND ol.released_at IS NULL
              AND o.supprime_le IS NULL
              AND o.status IN (\'en_attente\', \'confirmee\', \'en_cours\')
              AND (
                  o.status IN (\'confirmee\', \'en_cours\')
                  OR (:availability_start < o.return_date AND :availability_end > o.pickup_date)
              )
        )';
        $availabilityStart = (string) $filters['availability_start'];
        $availabilityEnd = (string) $filters['availability_end'];
        if (!empty($filters['available_only'])) {
            $where[] = '(' . $availabilitySql . ')';
            $parameters[':availability_start'] = $availabilityStart;
            $parameters[':availability_end'] = $availabilityEnd;
        }

        $whereSql = implode(' AND ', $where);
        $count = $this->pdo->prepare(
            'SELECT COUNT(*) FROM product p JOIN category cat ON cat.id = p.category_id WHERE ' . $whereSql
        );
        foreach ($parameters as $key => $value) {
            $count->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $count->execute();
        $total = (int) $count->fetchColumn();
        $pages = max(1, (int) ceil($total / $pageSize));
        $page = max(1, min($pages, $page));
        $offset = ($page - 1) * $pageSize;

        $sort = match ($filters['sort'] ?? 'name') {
            'price_asc' => 'p.price_per_day ASC',
            'price_desc' => 'p.price_per_day DESC',
            'recent' => 'p.created_at DESC',
            default => 'p.brand ASC, p.model ASC',
        };
        $selectAvailabilitySql = str_replace(
            [':availability_start', ':availability_end'],
            [':availability_start_select', ':availability_end_select'],
            $availabilitySql
        );
        $statement = $this->pdo->prepare(
            'SELECT p.id, p.category_id, cat.name AS category_name, p.brand, p.model,
                    p.year, p.seats, p.transmission, p.fuel, p.doors, p.luggage,
                    p.air_conditioning, p.price_per_day, p.deposit_amount, p.image_path,
                    p.status, p.plate_number, p.description, p.created_at,
                    (' . $selectAvailabilitySql . ') AS is_available
             FROM product p
             JOIN category cat ON cat.id = p.category_id
             WHERE ' . $whereSql . '
             ORDER BY ' . $sort . ', p.id DESC
             LIMIT :limit OFFSET :offset'
        );
        foreach ($parameters as $key => $value) {
            $statement->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $statement->bindValue(':availability_start_select', $availabilityStart);
        $statement->bindValue(':availability_end_select', $availabilityEnd);
        $statement->bindValue(':limit', $pageSize, PDO::PARAM_INT);
        $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
        $statement->execute();

        return [
            'products' => $statement->fetchAll(),
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
        ];
    }

    public function find(string $entity, int $id, ?int $ownerId = null): ?array
    {
        $config = $this->queryConfig($entity);
        $where = [$config['id'] . ' = :id', $config['deleted'] . ' IS NULL'];
        $parameters = [':id' => $id];
        if ($ownerId !== null && in_array($entity, ['customers', 'orders'], true)) {
            $where[] = $config['owner'] . ' = :owner_id';
            $parameters[':owner_id'] = $ownerId;
        }
        if ($entity === 'orders') {
            $where[] = 'c.supprime_le IS NULL';
            if ($ownerId !== null) {
                $where[] = 'o.customer_hidden_at IS NULL';
            }
        }

        $statement = $this->pdo->prepare(
            'SELECT ' . $config['select'] . ' FROM ' . $config['from']
            . ' WHERE ' . implode(' AND ', $where) . ' LIMIT 1'
        );
        $statement->execute($parameters);
        $record = $statement->fetch();
        if ($record === false) {
            return null;
        }

        if ($entity === 'orders') {
            $record['lines'] = $this->orderLines($id);
        }

        return $record;
    }

    public function vehicleDetail(int $id): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT p.id, p.category_id, cat.name AS category_name, p.brand, p.model,
                    p.year, p.seats, p.transmission, p.fuel, p.doors, p.luggage,
                    p.air_conditioning, p.price_per_day, p.deposit_amount, p.image_path,
                    p.status, p.description
             FROM product p
             JOIN category cat ON cat.id = p.category_id
             WHERE p.id = :id AND p.supprime_le IS NULL
             LIMIT 1'
        );
        $statement->execute([':id' => $id]);
        $vehicle = $statement->fetch();

        return $vehicle === false ? null : $vehicle;
    }

    public function vehicleReservations(int $id, string $today): array
    {
        $statement = $this->pdo->prepare(
            'SELECT o.pickup_date, o.return_date, o.status, o.status
             FROM order_line ol
             JOIN "order" o ON o.id = ol.order_id
             WHERE ol.product_id = :product_id
               AND ol.released_at IS NULL
               AND o.supprime_le IS NULL
               AND o.status IN (\'en_attente\', \'confirmee\', \'en_cours\')
               AND o.return_date > :today
             ORDER BY o.pickup_date, o.return_date'
        );
        $statement->execute([':product_id' => $id, ':today' => $today]);

        return $statement->fetchAll();
    }

    public function similarVehicles(int $categoryId, int $exceptId, int $limit = 3): array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, brand, model, image_path, price_per_day
             FROM product
             WHERE category_id = :category_id
               AND id <> :except_id
               AND supprime_le IS NULL
             ORDER BY brand COLLATE NOCASE, model COLLATE NOCASE, id DESC
             LIMIT :limit'
        );
        $statement->bindValue(':category_id', $categoryId, PDO::PARAM_INT);
        $statement->bindValue(':except_id', $exceptId, PDO::PARAM_INT);
        $statement->bindValue(':limit', max(1, min(6, $limit)), PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchAll();
    }

    public function rentalOptions(): array
    {
        return $this->pdo->query(
            'SELECT id, name, price_cents, billing_mode
             FROM rental_option
             WHERE name <> \'Siège bébé\'
             ORDER BY name'
        )->fetchAll();
    }

    public function rentalOptionExists(int $id): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT 1
             FROM rental_option
             WHERE id = :id AND name <> \'Siège bébé\'
             LIMIT 1'
        );
        $statement->execute([':id' => $id]);

        return $statement->fetchColumn() !== false;
    }

    public function customerForUser(int $userId): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, name, email
             FROM customer
             WHERE user_id = :user_id AND supprime_le IS NULL
             ORDER BY id
             LIMIT 1'
        );
        $statement->execute([':user_id' => $userId]);
        $customer = $statement->fetch();

        return $customer === false ? null : $customer;
    }

    public function categories(): array
    {
        return $this->pdo->query('SELECT id, name FROM category ORDER BY name')->fetchAll();
    }

    public function categoryExists(int $id): bool
    {
        $statement = $this->pdo->prepare('SELECT 1 FROM category WHERE id = :id LIMIT 1');
        $statement->execute([':id' => $id]);

        return $statement->fetchColumn() !== false;
    }

    public function plateNumberExists(string $plateNumber, ?int $exceptId = null): bool
    {
        $sql = 'SELECT 1 FROM product WHERE plate_number = :plate_number';
        $parameters = [':plate_number' => $plateNumber];
        if ($exceptId !== null) {
            $sql .= ' AND id <> :except_id';
            $parameters[':except_id'] = $exceptId;
        }
        $statement = $this->pdo->prepare($sql . ' LIMIT 1');
        $statement->execute($parameters);

        return $statement->fetchColumn() !== false;
    }

    public function activeProducts(): array
    {
        $statement = $this->pdo->prepare(
            'SELECT p.id, p.brand, p.model, p.seats, p.price_per_day, p.deposit_amount
             FROM product p
             WHERE p.status = \'disponible\' AND p.supprime_le IS NULL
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
                         OR (o.pickup_date <= :today_start AND o.return_date > :today_end)
                     )
               )
             ORDER BY p.brand, p.model'
        );
        $today = gmdate('Y-m-d');
        $statement->execute([':today_start' => $today, ':today_end' => $today]);

        return $statement->fetchAll();
    }

    public function setProductStatus(int $id, string $status): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE product SET status = :status WHERE id = :id AND supprime_le IS NULL'
        );
        $statement->execute([':status' => $status, ':id' => $id]);

        return $statement->rowCount() === 1;
    }

    public function activeOrdersForProductOnDate(int $productId, string $today): array
    {
        $statement = $this->pdo->prepare(
            'SELECT o.id, o.status,
                    (SELECT COUNT(*) FROM order_line l WHERE l.order_id = o.id) AS line_count
             FROM order_line ol
             JOIN "order" o ON o.id = ol.order_id
             WHERE ol.product_id = :product_id
               AND o.supprime_le IS NULL
               AND o.status IN (\'en_attente\', \'confirmee\', \'en_cours\')
               AND o.pickup_date <= :today_start
               AND o.return_date > :today_end'
        );
        $statement->execute([
            ':product_id' => $productId,
            ':today_start' => $today,
            ':today_end' => $today,
        ]);

        return $statement->fetchAll();
    }

    public function setOrderStatusById(int $id, string $status): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE "order"
             SET status = :status, updated_at = strftime(\'%Y-%m-%dT%H:%M:%fZ\', \'now\')
             WHERE id = :id AND supprime_le IS NULL'
        );
        $statement->execute([':status' => $status, ':id' => $id]);

        return $statement->rowCount() === 1;
    }

    public function releaseVehicleReservations(int $productId): void
    {
        $release = $this->pdo->prepare(
            'UPDATE order_line
             SET released_at = strftime(\'%Y-%m-%dT%H:%M:%fZ\', \'now\')
             WHERE product_id = :product_id
               AND released_at IS NULL
               AND order_id IN (
                   SELECT id FROM "order"
                   WHERE supprime_le IS NULL
                     AND status IN (\'en_attente\', \'confirmee\', \'en_cours\')
               )'
        );
        $release->execute([':product_id' => $productId]);

        $this->pdo->prepare(
            'UPDATE "order"
             SET customer_hidden_at = strftime(\'%Y-%m-%dT%H:%M:%fZ\', \'now\'),
                 status = CASE WHEN status = \'en_attente\' THEN \'annulee\' ELSE \'terminee\' END,
                 updated_at = strftime(\'%Y-%m-%dT%H:%M:%fZ\', \'now\')
             WHERE supprime_le IS NULL
               AND customer_hidden_at IS NULL
               AND status IN (\'en_attente\', \'confirmee\', \'en_cours\')
               AND NOT EXISTS (
                   SELECT 1 FROM order_line
                   WHERE order_line.order_id = "order".id
                     AND order_line.released_at IS NULL
               )
               AND EXISTS (
                   SELECT 1 FROM order_line
                   WHERE order_line.order_id = "order".id
                     AND order_line.product_id = :product_id
               )'
        )->execute([':product_id' => $productId]);
    }

    public function completeOrder(int $id, ?int $ownerId): bool
    {
        $transactionStarted = false;
        try {
            $this->pdo->exec('BEGIN IMMEDIATE');
            $transactionStarted = true;

            $order = $this->find('orders', $id, $ownerId);
            if ($order === null || !in_array($order['status'], ['en_attente', 'confirmee', 'en_cours'], true)) {
                $this->pdo->exec('ROLLBACK');
                $transactionStarted = false;

                return false;
            }

            $releaseLines = $this->pdo->prepare(
                'UPDATE order_line
                 SET released_at = strftime(\'%Y-%m-%dT%H:%M:%fZ\', \'now\')
                 WHERE order_id = :order_id AND released_at IS NULL'
            );
            $releaseLines->execute([':order_id' => $id]);

            $makeVehiclesAvailable = $this->pdo->prepare(
                'UPDATE product
                 SET status = \'disponible\'
                 WHERE supprime_le IS NULL
                   AND id IN (
                       SELECT product_id FROM order_line WHERE order_id = :order_id
                   )'
            );
            $makeVehiclesAvailable->execute([':order_id' => $id]);

            $update = $this->pdo->prepare(
                'UPDATE "order"
                 SET status = \'terminee\',
                     customer_hidden_at = COALESCE(
                         customer_hidden_at,
                         strftime(\'%Y-%m-%dT%H:%M:%fZ\', \'now\')
                     ),
                     updated_at = strftime(\'%Y-%m-%dT%H:%M:%fZ\', \'now\')
                 WHERE id = :id AND supprime_le IS NULL'
            );
            $update->execute([':id' => $id]);
            if ($update->rowCount() !== 1) {
                throw new RuntimeException('La réservation n’a pas pu être terminée.');
            }

            $this->pdo->exec('COMMIT');
            $transactionStarted = false;

            return true;
        } catch (\Throwable $exception) {
            if ($transactionStarted) {
                $this->pdo->exec('ROLLBACK');
            }
            throw $exception;
        }
    }

    public function transaction(callable $callback): mixed
    {
        $this->pdo->beginTransaction();
        try {
            $result = $callback();
            $this->pdo->commit();

            return $result;
        } catch (\Throwable $exception) {
            $this->pdo->rollBack();
            throw $exception;
        }
    }

    public function createCustomer(array $record, ?int $ownerId): int
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO customer (name, email, phone, address, user_id)
             VALUES (:name, :email, :phone, :address, :user_id)'
        );
        $statement->execute([
            ':name' => $record['name'],
            ':email' => $record['email'],
            ':phone' => $record['phone'],
            ':address' => $record['address'],
            ':user_id' => $ownerId,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function createProduct(array $record): int
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO product
                (category_id, brand, model, year, seats, transmission, fuel, doors, luggage,
                 air_conditioning, price_per_day, deposit_amount, image_path, status,
                 plate_number, description)
             VALUES
                (:category_id, :brand, :model, :year, :seats, :transmission, :fuel, :doors, :luggage,
                 :air_conditioning, :price_per_day, :deposit_amount, :image_path, :status,
                 :plate_number, :description)'
        );
        $statement->execute([
            ':category_id' => $record['category_id'],
            ':brand' => $record['brand'],
            ':model' => $record['model'],
            ':year' => $record['year'],
            ':seats' => $record['seats'],
            ':transmission' => $record['transmission'],
            ':fuel' => $record['fuel'],
            ':doors' => $record['doors'],
            ':luggage' => $record['luggage'],
            ':air_conditioning' => $record['air_conditioning'],
            ':price_per_day' => $record['price_per_day'],
            ':deposit_amount' => $record['deposit_amount'],
            ':image_path' => $record['image_path'],
            ':status' => $record['status'],
            ':plate_number' => $record['plate_number'],
            ':description' => $record['description'],
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function createOrder(array $record, ?int $ownerId, callable $assertAvailable): int
    {
        $transactionStarted = false;
        try {
            $this->pdo->exec('BEGIN IMMEDIATE');
            $transactionStarted = true;

            $customerQuery = $this->pdo->prepare(
                'SELECT id FROM customer
                 WHERE id = :id AND supprime_le IS NULL'
                 . ($ownerId === null ? '' : ' AND user_id = :owner_id')
                 . ' LIMIT 1'
            );
            $customerParameters = [':id' => $record['customer_id']];
            if ($ownerId !== null) {
                $customerParameters[':owner_id'] = $ownerId;
            }
            $customerQuery->execute($customerParameters);
            if ($customerQuery->fetchColumn() === false) {
                throw new RuntimeException('Le client sélectionné est introuvable.');
            }

            $optionQuery = $this->pdo->prepare(
                'SELECT 1
                 FROM rental_option
                 WHERE id = :id AND name <> \'Siège bébé\'
                 LIMIT 1'
            );
            foreach ($record['lines'] as $line) {
                foreach ($line['rental_option_ids'] as $optionId) {
                    $optionQuery->execute([':id' => $optionId]);
                    if ($optionQuery->fetchColumn() === false) {
                        throw new FieldValidationException(
                            'option_ids_' . $line['field_index'],
                            'Une option sélectionnée n’est plus disponible.'
                        );
                    }
                }
            }

            foreach ($record['lines'] as $line) {
                $assertAvailable(
                    (int) $line['product_id'],
                    $record['pickup_date'],
                    $record['return_date'],
                    (int) $line['field_index']
                );
            }

            $insertOrder = $this->pdo->prepare(
                'INSERT INTO "order"
                    (reference, customer_id, status, pickup_date, return_date, pickup_location, return_location)
                 VALUES
                    (:reference, :customer_id, :status, :pickup_date, :return_date, :pickup_location, :return_location)'
            );
            $insertOrder->execute([
                ':reference' => $record['reference'],
                ':customer_id' => $record['customer_id'],
                ':status' => 'en_attente',
                ':pickup_date' => $record['pickup_date'],
                ':return_date' => $record['return_date'],
                ':pickup_location' => $record['pickup_location'],
                ':return_location' => $record['return_location'],
            ]);
            $orderId = (int) $this->pdo->lastInsertId();
            $productQuery = $this->pdo->prepare(
                'SELECT id, brand, model, price_per_day
                 FROM product
                 WHERE id = :id AND status = \'disponible\' AND supprime_le IS NULL
                 LIMIT 1'
            );
            $insertLine = $this->pdo->prepare(
                'INSERT INTO order_line
                    (order_id, product_id, product_name_snapshot, quantity, unit_price_cents)
                 VALUES (:order_id, :product_id, :name, :quantity, :price_cents)'
            );
            $insertOption = $this->pdo->prepare(
                'INSERT INTO order_line_rental_option (order_line_id, rental_option_id)
                 VALUES (:line_id, :option_id)'
            );
            foreach ($record['lines'] as $line) {
                $productQuery->execute([':id' => $line['product_id']]);
                $product = $productQuery->fetch();
                if ($product === false) {
                    throw new RuntimeException('Un produit sélectionné est introuvable.');
                }
                $insertLine->execute([
                    ':order_id' => $orderId,
                    ':product_id' => $product['id'],
                    ':name' => $product['brand'] . ' ' . $product['model'],
                    ':quantity' => $line['quantity'],
                    ':price_cents' => $product['price_per_day'],
                ]);
                $lineId = (int) $this->pdo->lastInsertId();
                foreach ($line['rental_option_ids'] as $optionId) {
                    $insertOption->execute([
                        ':line_id' => $lineId,
                        ':option_id' => $optionId,
                    ]);
                }
            }
            $this->pdo->exec('COMMIT');
            $transactionStarted = false;

            return $orderId;
        } catch (\Throwable $exception) {
            if ($transactionStarted) {
                $this->pdo->exec('ROLLBACK');
            }
            throw $exception;
        }
    }

    public function updateCustomer(int $id, array $record, ?int $ownerId): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE customer
             SET name = :name, email = :email, phone = :phone, address = :address
             WHERE id = :id AND supprime_le IS NULL'
             . ($ownerId === null ? '' : ' AND user_id = :owner_id')
        );
        $parameters = [
            ':name' => $record['name'],
            ':email' => $record['email'],
            ':phone' => $record['phone'],
            ':address' => $record['address'],
            ':id' => $id,
        ];
        if ($ownerId !== null) {
            $parameters[':owner_id'] = $ownerId;
        }
        $statement->execute($parameters);

        return $statement->rowCount() === 1;
    }

    public function updateProduct(int $id, array $record): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE product
             SET category_id = :category_id, brand = :brand, model = :model, year = :year,
                 seats = :seats, transmission = :transmission, fuel = :fuel, doors = :doors,
                 luggage = :luggage, air_conditioning = :air_conditioning,
                 price_per_day = :price_per_day, deposit_amount = :deposit_amount,
                 image_path = :image_path, status = :status, plate_number = :plate_number,
                 description = :description
             WHERE id = :id AND supprime_le IS NULL'
        );
        $statement->execute([
            ':category_id' => $record['category_id'],
            ':brand' => $record['brand'],
            ':model' => $record['model'],
            ':year' => $record['year'],
            ':seats' => $record['seats'],
            ':transmission' => $record['transmission'],
            ':fuel' => $record['fuel'],
            ':doors' => $record['doors'],
            ':luggage' => $record['luggage'],
            ':air_conditioning' => $record['air_conditioning'],
            ':price_per_day' => $record['price_per_day'],
            ':deposit_amount' => $record['deposit_amount'],
            ':image_path' => $record['image_path'],
            ':status' => $record['status'],
            ':plate_number' => $record['plate_number'],
            ':description' => $record['description'],
            ':id' => $id,
        ]);

        return $statement->rowCount() === 1;
    }

    /**
     * Modifie une réservation dans une transaction (BEGIN IMMEDIATE) : la lecture de l'état
     * actuel, le contrôle de disponibilité fait par $resolve et l'écriture ne peuvent pas être
     * séparés par une autre écriture. $resolve reçoit la réservation actuelle (avec ses lignes)
     * et retourne les nouvelles valeurs ; s'il lève une exception, rien n'est écrit.
     *
     * @param callable(array): array{status: string, pickup_date: string, return_date: string,
     *     pickup_location: string, return_location: string} $resolve
     */
    public function updateOrder(int $id, ?int $ownerId, callable $resolve): bool
    {
        $transactionStarted = false;
        try {
            $this->pdo->exec('BEGIN IMMEDIATE');
            $transactionStarted = true;

            $current = $this->find('orders', $id, $ownerId);
            if ($current === null) {
                $this->pdo->exec('ROLLBACK');
                $transactionStarted = false;

                return false;
            }

            $changes = $resolve($current);
            $statement = $this->pdo->prepare(
                'UPDATE "order"
                 SET status = :status, pickup_date = :pickup_date, return_date = :return_date,
                     pickup_location = :pickup_location, return_location = :return_location,
                     updated_at = strftime(\'%Y-%m-%dT%H:%M:%fZ\', \'now\')
                 WHERE id = :id AND supprime_le IS NULL'
            );
            $statement->execute([
                ':status' => $changes['status'],
                ':pickup_date' => $changes['pickup_date'],
                ':return_date' => $changes['return_date'],
                ':pickup_location' => $changes['pickup_location'],
                ':return_location' => $changes['return_location'],
                ':id' => $id,
            ]);
            if ($statement->rowCount() !== 1) {
                throw new RuntimeException('La réservation n’a pas pu être modifiée.');
            }

            // Le trigger order_dates_total_update recalcule déjà le total ; on le refait
            // explicitement pour ne pas dépendre de la présence du trigger en base.
            $this->pdo->prepare(
                'UPDATE "order"
                 SET total_cents = (SELECT total_cents FROM order_totals WHERE order_id = :order_id)
                 WHERE id = :id'
            )->execute([':order_id' => $id, ':id' => $id]);

            $this->pdo->exec('COMMIT');
            $transactionStarted = false;

            return true;
        } catch (\Throwable $exception) {
            if ($transactionStarted) {
                $this->pdo->exec('ROLLBACK');
            }
            throw $exception;
        }
    }

    public function updateOrderStatus(int $id, string $status, ?int $ownerId): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE "order"
             SET status = :status, updated_at = strftime(\'%Y-%m-%dT%H:%M:%fZ\', \'now\')
             WHERE id = :id AND supprime_le IS NULL'
             . ($ownerId === null
                ? ''
                : ' AND EXISTS (
                    SELECT 1 FROM customer c
                    WHERE c.id = "order".customer_id AND c.user_id = :owner_id
                 )')
        );
        $parameters = [':status' => $status, ':id' => $id];
        if ($ownerId !== null) {
            $parameters[':owner_id'] = $ownerId;
        }
        $statement->execute($parameters);

        return $statement->rowCount() === 1;
    }

    public function softDelete(string $entity, int $id, ?int $ownerId): bool
    {
        $config = $this->queryConfig($entity);
        $table = $config['table'];
        $where = ['id = :id', 'supprime_le IS NULL'];
        $parameters = [':id' => $id, ':deleted_at' => gmdate('Y-m-d\TH:i:s\Z')];
        if ($ownerId !== null && $entity === 'customers') {
            $where[] = 'user_id = :owner_id';
            $parameters[':owner_id'] = $ownerId;
        }
        if ($entity === 'orders' && $ownerId !== null) {
            $where[] = 'EXISTS (
                SELECT 1 FROM customer c
                WHERE c.id = "order".customer_id AND c.user_id = :owner_id
            )';
            $parameters[':owner_id'] = $ownerId;
        }
        $statement = $this->pdo->prepare(
            'UPDATE ' . $table . ' SET supprime_le = :deleted_at WHERE ' . implode(' AND ', $where)
        );
        $statement->execute($parameters);

        return $statement->rowCount() === 1;
    }

    public function restore(string $entity, int $id, ?int $ownerId): bool
    {
        $config = $this->queryConfig($entity);
        $where = ['id = :id', 'supprime_le IS NOT NULL'];
        $parameters = [':id' => $id];
        if ($ownerId !== null && $entity === 'customers') {
            $where[] = 'user_id = :owner_id';
            $parameters[':owner_id'] = $ownerId;
        } elseif ($ownerId !== null && $entity === 'orders') {
            $where[] = 'EXISTS (
                SELECT 1 FROM customer c
                WHERE c.id = "order".customer_id AND c.user_id = :owner_id
            )';
            $parameters[':owner_id'] = $ownerId;
        }
        $statement = $this->pdo->prepare(
            'UPDATE ' . $config['table'] . ' SET supprime_le = NULL WHERE ' . implode(' AND ', $where)
        );
        $statement->execute($parameters);

        return $statement->rowCount() === 1;
    }

    public function findTrashed(string $entity, int $id): ?array
    {
        $config = $this->queryConfig($entity);
        $statement = $this->pdo->prepare(
            'SELECT ' . $config['select'] . ' FROM ' . $config['from']
            . ' WHERE ' . $config['id'] . ' = :id AND ' . $config['deleted'] . ' IS NOT NULL'
        );
        $statement->execute([':id' => $id]);
        $row = $statement->fetch();

        return $row === false ? null : $row;
    }

    /**
     * Nombre de réservations qui référencent la fiche (corbeille comprise) et que les clés
     * étrangères RESTRICT empêchent de laisser orphelines : client -> order, véhicule -> order_line.
     */
    public function purgeBlockers(string $entity, int $id): int
    {
        $sql = match ($entity) {
            'customers' => 'SELECT COUNT(*) FROM "order" WHERE customer_id = :id',
            'products' => 'SELECT COUNT(DISTINCT order_id) FROM order_line WHERE product_id = :id',
            default => null,
        };
        if ($sql === null) {
            return 0;
        }
        $statement = $this->pdo->prepare($sql);
        $statement->execute([':id' => $id]);

        return (int) $statement->fetchColumn();
    }

    public function orderCustomerInTrash(int $orderId, ?int $ownerId): bool
    {
        $sql = 'SELECT 1 FROM "order" o JOIN customer c ON c.id = o.customer_id
                WHERE o.id = :id AND c.supprime_le IS NOT NULL';
        $parameters = [':id' => $orderId];
        if ($ownerId !== null) {
            $sql .= ' AND c.user_id = :owner_id';
            $parameters[':owner_id'] = $ownerId;
        }
        $statement = $this->pdo->prepare($sql);
        $statement->execute($parameters);

        return $statement->fetchColumn() !== false;
    }

    /**
     * Suppression définitive d'un élément déjà dans la corbeille.
     *
     * @throws TrashActionRefusedException si une clé étrangère RESTRICT bloque la suppression
     */
    public function purge(string $entity, int $id, ?int $actorId): bool
    {
        $config = $this->queryConfig($entity);
        $this->pdo->beginTransaction();
        try {
            $statement = $this->pdo->prepare(
                'DELETE FROM ' . $config['table'] . ' WHERE id = :id AND supprime_le IS NOT NULL'
            );
            $statement->execute([':id' => $id]);
            $deleted = $statement->rowCount() === 1;
            if ($deleted) {
                $this->pdo->prepare(
                    'INSERT INTO audit_log (actor_id, entity_type, entity_id, action)
                     VALUES (:actor_id, :entity_type, :entity_id, \'purge\')'
                )->execute([':actor_id' => $actorId, ':entity_type' => $entity, ':entity_id' => $id]);
            }
            $this->pdo->commit();

            return $deleted;
        } catch (PDOException $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            // 23000 : violation d'intégrité (clé étrangère RESTRICT) ; jamais de SQL brut vers l'écran.
            if ((string) $exception->getCode() === '23000') {
                throw new TrashActionRefusedException(
                    'Suppression définitive impossible : des données liées existent encore.'
                );
            }
            throw $exception;
        }
    }

<<<<<<< HEAD
    /**
     * Chiffres du tableau de bord. Ils utilisent EXACTEMENT les mêmes filtres que la liste
     * des réservations (applyOrderFilters) : supprime_le, client supprimé, propriétaire,
     * réservations annulées, période. Chaque chiffre correspond donc à une URL de liste.
     */
    public function dashboard(?int $ownerId, Period $period): array
    {
        $count = function (array $filters) use ($ownerId): array {
            $where = ['o.supprime_le IS NULL'];
            $parameters = [];
            $this->applyOrderFilters($where, $parameters, $filters, $ownerId, false);
            $statement = $this->pdo->prepare(
                'SELECT COUNT(*) AS order_count, COALESCE(SUM(o.total_cents), 0) AS total_cents
                 FROM "order" o JOIN customer c ON c.id = o.customer_id
                 WHERE ' . implode(' AND ', $where)
            );
            $statement->execute($parameters);

            return $statement->fetch();
        };

        $today = $count(['periode' => 'jour', 'exclure_annulees' => '1']);
        $revenue = $count(['periode' => $period->key, 'exclure_annulees' => '1']);
        $pending = $count(['periode' => $period->key, 'status' => 'en_attente']);
        $all = $count(['periode' => $period->key]);

        $where = ['o.supprime_le IS NULL'];
        $parameters = [];
        $this->applyOrderFilters(
            $where,
            $parameters,
            ['periode' => $period->key, 'exclure_annulees' => '1'],
            $ownerId,
            false
        );
        $daily = $this->pdo->prepare(
            'SELECT date(o.ordered_at) AS day, COALESCE(SUM(o.total_cents), 0) AS revenue_cents
             FROM "order" o JOIN customer c ON c.id = o.customer_id
             WHERE ' . implode(' AND ', $where) . '
             GROUP BY date(o.ordered_at)'
        );
        $daily->execute($parameters);
        $byDay = [];
        foreach ($daily->fetchAll() as $row) {
            $byDay[(string) $row['day']] = (int) $row['revenue_cents'];
        }
        $series = [];
        foreach ($period->days() as $day) {
            $series[] = ['day' => $day, 'revenue_cents' => $byDay[$day] ?? 0];
        }

        return [
            'summary' => [
                'today_count' => (int) $today['order_count'],
                'revenue_cents' => (int) $revenue['total_cents'],
                'pending_count' => (int) $pending['order_count'],
                // Non affiché : conservé pour les appelants existants.
                'order_count' => (int) $all['order_count'],
            ],
            'daily' => $series,
        ];
    }

    /**
     * Filtres propres aux réservations, partagés par la liste ET le tableau de bord.
     * Une seule règle pour supprime_le (réservation et client), le propriétaire et les annulées.
     *
     * Paramètres GET reconnus : history, status (liste blanche), periode (jour|7j|30j|mois),
     * exclure_annulees (1). Toute autre valeur est ignorée.
     */
    private function applyOrderFilters(
        array &$where,
        array &$parameters,
        array $filters,
        ?int $ownerId,
        bool $trashOnly
    ): void {
        if ($ownerId !== null) {
            $where[] = 'c.user_id = :owner_id';
            $parameters[':owner_id'] = $ownerId;
        }
        if (!$trashOnly) {
            $where[] = 'c.supprime_le IS NULL';
            if ($ownerId !== null) {
                $where[] = 'o.customer_hidden_at IS NULL';
            }
        }
        if (!empty($filters['history'])) {
            $where[] = 'o.status IN (\'terminee\', \'annulee\')';
        }
        $status = $filters['status'] ?? '';
        if (is_string($status) && in_array(
            $status,
=======
    public function dashboardForPeriod(?int $ownerId, array $period): array
    {
        $today = new \DateTimeImmutable('today', new \DateTimeZone('UTC'));
        $todayStart = $today->format('Y-m-d');
        $tomorrow = $today->modify('+1 day')->format('Y-m-d');

        $periodFilters = [
            'from' => $period['from'],
            'to' => $period['to'],
        ];
        $revenueFilters = $periodFilters;
        $revenueFilters['exclude_cancelled'] = '1';
        $revenueFilter = $this->orderFilters($revenueFilters, $ownerId, false);
        $revenueQuery = $this->pdo->prepare(
            'SELECT COALESCE(SUM(o.total_cents), 0)
             FROM "order" o JOIN customer c ON c.id = o.customer_id
             WHERE ' . implode(' AND ', $revenueFilter['where'])
        );
        $revenueQuery->execute($revenueFilter['parameters']);
        $revenue = (int) $revenueQuery->fetchColumn();

        $pendingFilters = $periodFilters;
        unset($pendingFilters['exclude_cancelled']);
        $pendingFilters['status'] = 'en_attente';
        $pendingFilter = $this->orderFilters($pendingFilters, $ownerId, false);
        $pendingQuery = $this->pdo->prepare(
            'SELECT COUNT(*)
             FROM "order" o JOIN customer c ON c.id = o.customer_id
             WHERE ' . implode(' AND ', $pendingFilter['where'])
        );
        $pendingQuery->execute($pendingFilter['parameters']);
        $pending = (int) $pendingQuery->fetchColumn();

        $periodFilter = $this->orderFilters($periodFilters, $ownerId, false);
        $periodCountQuery = $this->pdo->prepare(
            'SELECT COUNT(*)
             FROM "order" o JOIN customer c ON c.id = o.customer_id
             WHERE ' . implode(' AND ', $periodFilter['where'])
        );
        $periodCountQuery->execute($periodFilter['parameters']);
        $periodOrderCount = (int) $periodCountQuery->fetchColumn();

        $todayFilter = $this->orderFilters([
            'from' => $todayStart,
            'to' => $todayStart,
        ], $ownerId, false);
        $todayQuery = $this->pdo->prepare(
            'SELECT COUNT(*)
             FROM "order" o JOIN customer c ON c.id = o.customer_id
             WHERE ' . implode(' AND ', $todayFilter['where'])
        );
        $todayQuery->execute($todayFilter['parameters']);
        $todayCount = (int) $todayQuery->fetchColumn();

        $dailyFilter = $this->orderFilters($periodFilters, $ownerId, false);
        $dailyQuery = $this->pdo->prepare(
            'SELECT date(o.ordered_at) AS day, COALESCE(SUM(o.total_cents), 0) AS revenue_cents
             FROM "order" o JOIN customer c ON c.id = o.customer_id
             WHERE ' . implode(' AND ', $dailyFilter['where']) . '
             GROUP BY date(o.ordered_at)
             ORDER BY day'
        );
        $dailyQuery->execute($dailyFilter['parameters']);

        return [
            'summary' => [
                'order_count' => $periodOrderCount,
                'today_count' => $todayCount,
                'pending_count' => $pending,
                'revenue_cents' => $revenue,
            ],
            'daily' => $dailyQuery->fetchAll(),
        ];
    }

    private function orderFilters(array $filters, ?int $ownerId, bool $trashOnly): array
    {
        $where = [$trashOnly ? 'o.supprime_le IS NOT NULL' : 'o.supprime_le IS NULL'];
        $parameters = [];

        if (!$trashOnly) {
            $where[] = 'c.supprime_le IS NULL';
            if ($ownerId !== null) {
                $where[] = 'c.user_id = :owner_id';
                $where[] = 'o.customer_hidden_at IS NULL';
                $parameters[':owner_id'] = $ownerId;
            }
        }

        if (!empty($filters['history'])) {
            $where[] = 'o.status IN (\'terminee\', \'annulee\')';
        }

        $query = trim((string) ($filters['q'] ?? ''));
        if ($query !== '') {
            $where[] = '(o.reference LIKE :search_reference OR c.name LIKE :search_customer)';
            $parameters[':search_reference'] = '%' . $query . '%';
            $parameters[':search_customer'] = '%' . $query . '%';
        }

        if (in_array(
            $filters['status'] ?? '',
>>>>>>> 6585b8a783a51169fc6947716e6d00ff19d397bb
            ['en_attente', 'confirmee', 'en_cours', 'terminee', 'annulee'],
            true
        )) {
            $where[] = 'o.status = :status';
<<<<<<< HEAD
            $parameters[':status'] = $status;
        }
        if (($filters['exclure_annulees'] ?? null) === '1') {
            $where[] = 'o.status <> \'annulee\'';
        }
        $period = Period::forList($filters['periode'] ?? null);
        if ($period !== null) {
            $where[] = 'date(o.ordered_at) BETWEEN :period_from AND :period_to';
            $parameters[':period_from'] = $period->from;
            $parameters[':period_to'] = $period->to;
        }
=======
            $parameters[':status'] = $filters['status'];
        }

        if (($filters['exclude_cancelled'] ?? '') === '1') {
            $where[] = 'o.status <> \'annulee\'';
        }

        foreach (['from' => '>=', 'to' => '<'] as $key => $operator) {
            if (!isset($filters[$key]) || $filters[$key] === '') {
                continue;
            }
            $date = $filters[$key];
            if (!is_string($date) || !$this->isIsoDate($date)) {
                throw new \InvalidArgumentException('Période de réservation invalide.');
            }

            $placeholder = ':date_' . $key;
            $where[] = 'date(o.ordered_at) ' . $operator . ' date(' . $placeholder . ', '
                . ($key === 'to' ? '\'+1 day\'' : '\'0 day\'') . ')';
            $parameters[$placeholder] = $date;
        }

        return ['where' => $where, 'parameters' => $parameters];
    }

    private function isIsoDate(string $date): bool
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date, new \DateTimeZone('UTC'));
        $errors = \DateTimeImmutable::getLastErrors();

        return $parsed !== false
            && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
            && $parsed->format('Y-m-d') === $date;
>>>>>>> 6585b8a783a51169fc6947716e6d00ff19d397bb
    }

    private function orderLines(int $orderId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT line.product_id, line.product_name_snapshot AS name,
                    line.quantity, line.unit_price_cents, line.released_at,
                    COALESCE((
                        SELECT GROUP_CONCAT(rental.name, \', \')
                        FROM order_line_rental_option AS selected
                        JOIN rental_option AS rental ON rental.id = selected.rental_option_id
                        WHERE selected.order_line_id = line.id
                    ), \'\') AS rental_options,
                    COALESCE((
                        SELECT SUM(
                            CASE rental.billing_mode
                                WHEN \'per_day\' THEN rental.price_cents
                                    * CAST(julianday(reservation.return_date)
                                        - julianday(reservation.pickup_date) AS INTEGER)
                                ELSE rental.price_cents
                            END
                        )
                        FROM order_line_rental_option AS selected
                        JOIN rental_option AS rental ON rental.id = selected.rental_option_id
                        WHERE selected.order_line_id = line.id
                    ), 0) AS options_total_cents
             FROM order_line AS line
             JOIN "order" AS reservation ON reservation.id = line.order_id
             WHERE line.order_id = :order_id
             ORDER BY line.id'
        );
        $statement->execute([':order_id' => $orderId]);

        return $statement->fetchAll();
    }

    private function queryConfig(string $entity): array
    {
        $configs = [
            'customers' => [
                'table' => 'customer',
                'id' => 'c.id',
                'deleted' => 'c.supprime_le',
                'owner' => 'c.user_id',
                'from' => 'customer c',
                'select' => 'c.id, c.name, c.email, c.phone, c.address, c.created_at, c.user_id, c.supprime_le',
                'search' => ['c.name', 'COALESCE(c.email, \'\')', 'COALESCE(c.phone, \'\')'],
                'sort' => ['id' => 'c.id', 'name' => 'c.name', 'created_at' => 'c.created_at'],
            ],
            'products' => [
                'table' => 'product',
                'id' => 'p.id',
                'deleted' => 'p.supprime_le',
                'from' => 'product p JOIN category cat ON cat.id = p.category_id',
                'select' => 'p.id, p.category_id, cat.name AS category_name, p.brand, p.model,
                    p.year, p.seats, p.transmission, p.fuel, p.doors, p.luggage,
                    p.air_conditioning, p.price_per_day, p.deposit_amount, p.image_path,
                    p.status, p.plate_number, p.description, p.created_at, p.supprime_le',
                'search' => ['p.brand', 'p.model', 'p.plate_number', 'COALESCE(p.description, \'\')', 'cat.name'],
                'sort' => [
                    'id' => 'p.id',
                    'name' => 'p.model',
                    'plate_number' => 'p.plate_number',
                    'price_per_day' => 'p.price_per_day',
                    'created_at' => 'p.created_at',
                ],
            ],
            'orders' => [
                'table' => '"order"',
                'id' => 'o.id',
                'deleted' => 'o.supprime_le',
                'owner' => 'c.user_id',
                'from' => '"order" o JOIN customer c ON c.id = o.customer_id',
                'select' => 'o.id, o.reference, o.customer_id, c.name AS customer_name,
                    o.status, o.pickup_date, o.return_date, o.pickup_location, o.return_location,
                    o.ordered_at, o.total_cents, o.created_at, o.supprime_le',
                'search' => ['o.reference', 'c.name'],
                'sort' => [
                    'id' => 'o.id',
                    'reference' => 'o.reference',
                    'status' => 'o.status',
                    'ordered_at' => 'o.ordered_at',
                    'total_cents' => 'o.total_cents',
                    'created_at' => 'o.created_at',
                ],
            ],
        ];

        if (!isset($configs[$entity])) {
            throw new \InvalidArgumentException('Type de fiche inconnu.');
        }

        return $configs[$entity];
    }
}
