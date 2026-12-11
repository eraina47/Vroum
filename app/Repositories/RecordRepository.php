<?php

declare(strict_types=1);

namespace Vroum\Repositories;

use PDO;
use PDOException;
use RuntimeException;
use Vroum\Support\FieldValidationException;
use Vroum\Support\Period;
use Vroum\Support\TrashActionRefusedException;
use Vroum\Services\AuditLogService;

final class RecordRepository
{
    private readonly AuditLogService $audit;
    private bool $inImmediateTransaction = false;

    public function __construct(private readonly PDO $pdo, ?AuditLogService $audit = null)
    {
        $this->audit = $audit ?? new AuditLogService($pdo);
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
        if (($filters['max_budget_ariary'] ?? '') !== '') {
            if (($filters['rental_days'] ?? 0) > 0) {
                $where[] = 'p.price_per_day * :budget_days <= :max_budget_ariary';
                $parameters[':budget_days'] = (int) $filters['rental_days'];
            } else {
                $where[] = 'p.price_per_day <= :max_budget_ariary';
            }
            $parameters[':max_budget_ariary'] = (int) $filters['max_budget_ariary'];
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
        return $this->listRecordsPage($entity, $filters, $ownerId, $trashOnly, $page, $pageSize)['records'];
    }

    public function listRecordsPage(
        string $entity,
        array $filters = [],
        ?int $ownerId = null,
        bool $trashOnly = false,
        int $page = 1,
        int $pageSize = 25
    ): array {
        $config = $this->queryConfig($entity);
        if ($entity === 'orders') {
            $where = [$trashOnly ? 'o.supprime_le IS NOT NULL' : 'o.supprime_le IS NULL'];
            $parameters = [];
            $this->applyOrderFilters($where, $parameters, $filters, $ownerId, $trashOnly);
        } else {
            $where = [$trashOnly ? $config['deleted'] . ' IS NOT NULL' : $config['deleted'] . ' IS NULL'];
            $parameters = [];
            if ($ownerId !== null && $entity === 'customers') {
                $where[] = $config['owner'] . ' = :owner_id';
                $parameters[':owner_id'] = $ownerId;
            }
            $query = trim(is_string($filters['q'] ?? null) ? $filters['q'] : '');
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

        $defaultSort = match ($entity) {
            'customers', 'products' => 'name',
            'orders' => 'ordered_at',
            default => 'created_at',
        };
        $sort = is_string($filters['sort'] ?? null) ? $filters['sort'] : $defaultSort;
        $sortColumn = $config['sort'][$sort] ?? $config['sort'][$defaultSort];
        $defaultDirection = $entity === 'orders' ? 'desc' : 'asc';
        $directionValue = is_string($filters['direction'] ?? null)
            ? $filters['direction']
            : $defaultDirection;
        $direction = strtolower($directionValue) === 'asc'
            ? 'ASC'
            : 'DESC';
        $sortOrder = is_array($sortColumn)
            ? implode(', ', array_map(static fn (string $column): string => $column . ' ' . $direction, $sortColumn))
            : $sortColumn . ' ' . $direction;
        $page = max(1, min(100000, $page));
        $pageSize = max(1, min(100, $pageSize));
        $count = $this->pdo->prepare(
            'SELECT COUNT(*) FROM ' . $config['from'] . ' WHERE ' . implode(' AND ', $where)
        );
        $count->execute($parameters);
        $total = (int) $count->fetchColumn();
        $pages = max(1, (int) ceil($total / $pageSize));
        $page = min($page, $pages);
        $offset = ($page - 1) * $pageSize;

        $statement = $this->pdo->prepare(
            'SELECT ' . $config['select'] . ' FROM ' . $config['from']
            . ' WHERE ' . implode(' AND ', $where)
            . ' ORDER BY ' . $sortOrder . ', ' . $config['id'] . ' DESC'
            . ' LIMIT :limit OFFSET :offset'
        );
        foreach ($parameters as $key => $value) {
            $statement->bindValue($key, $value);
        }
        $statement->bindValue(':limit', $pageSize, PDO::PARAM_INT);
        $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
        $statement->execute();

        return [
            'records' => $statement->fetchAll(),
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
            'page_size' => $pageSize,
        ];
    }

    public function catalogPage(array $filters, int $page, int $pageSize = 12): array
    {
        $pageSize = max(1, min(100, $pageSize));
        $page = max(1, min(100000, $page));
        $where = ['p.supprime_le IS NULL'];
        $parameters = [];
        $query = trim(is_string($filters['q'] ?? null) ? $filters['q'] : '');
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
            'budget_ariary' => ['column' => 'p.price_per_day * :budget_days', 'parameter' => ':budget_ariary'],
        ] as $key => $filter) {
            if (!array_key_exists($key, $filters)) {
                continue;
            }
            $operator = $key === 'budget_ariary' ? '<=' : '=';
            $where[] = $filter['column'] . ' ' . $operator . ' ' . $filter['parameter'];
            $parameters[$filter['parameter']] = $filters[$key];
            if ($key === 'budget_ariary') {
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
            'SELECT id, name, price_ariary, billing_mode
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

    public function setProductStatus(int $id, string $status, ?int $actorId = null): bool
    {
        $update = function () use ($id, $status, $actorId): bool {
            $statement = $this->pdo->prepare(
                'UPDATE product SET status = :status WHERE id = :id AND supprime_le IS NULL'
            );
            $statement->execute([':status' => $status, ':id' => $id]);
            if ($statement->rowCount() !== 1) {
                return false;
            }
            $this->audit->record($actorId, 'product', $id, 'updated');

            return true;
        };

        return $this->pdo->inTransaction() || $this->inImmediateTransaction
            ? $update()
            : $this->transaction($update);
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

    /** Statut actuel d'une réservation ; avec $ownerId, seulement si elle appartient à ce client. */
    public function orderStatus(int $id, ?int $ownerId): ?string
    {
        $statement = $this->pdo->prepare(
            'SELECT o.status FROM "order" o
             JOIN customer c ON c.id = o.customer_id
             WHERE o.id = :id AND o.supprime_le IS NULL'
            . ($ownerId === null
                ? ''
                : ' AND c.user_id = :owner_id AND c.supprime_le IS NULL AND o.customer_hidden_at IS NULL')
        );
        $parameters = [':id' => $id];
        if ($ownerId !== null) {
            $parameters[':owner_id'] = $ownerId;
        }
        $statement->execute($parameters);
        $status = $statement->fetchColumn();

        return $status === false ? null : (string) $status;
    }

    /**
     * Écrit le nouveau statut et la ligne d'historique. À appeler uniquement depuis
     * RecordService::changeOrderStatus(), qui vérifie la transition et ouvre la transaction.
     */
    public function writeOrderStatus(int $id, string $oldStatus, string $newStatus, ?int $actorId): void
    {
        $statement = $this->pdo->prepare(
            'UPDATE "order"
             SET status = :new_status, updated_at = strftime(\'%Y-%m-%dT%H:%M:%fZ\', \'now\')
             WHERE id = :id AND status = :old_status AND supprime_le IS NULL'
        );
        $statement->execute([':new_status' => $newStatus, ':old_status' => $oldStatus, ':id' => $id]);
        if ($statement->rowCount() !== 1) {
            throw new RuntimeException('Le statut de la réservation n’a pas pu être modifié.');
        }
        $this->pdo->prepare(
            'INSERT INTO order_status_history (order_id, old_status, new_status, changed_by_user_id)
             VALUES (:order_id, :old_status, :new_status, :user_id)'
        )->execute([
            ':order_id' => $id,
            ':old_status' => $oldStatus,
            ':new_status' => $newStatus,
            ':user_id' => $actorId,
        ]);
        $this->audit->record($actorId, 'order', $id, 'updated');
    }

    public function orderStatusHistory(int $orderId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT h.old_status, h.new_status, h.changed_at, u.display_name AS author_name
             FROM order_status_history h
             LEFT JOIN "user" u ON u.id = h.changed_by_user_id
             WHERE h.order_id = :order_id
             ORDER BY h.changed_at, h.id'
        );
        $statement->execute([':order_id' => $orderId]);

        return $statement->fetchAll();
    }

    /** Effets d'une réservation terminée : voitures libérées et réservation masquée au client. */
    public function releaseCompletedOrder(int $id, ?int $actorId): void
    {
        $vehicles = $this->pdo->prepare(
            'SELECT product.id
             FROM order_line
             JOIN product ON product.id = order_line.product_id
             WHERE order_line.order_id = :order_id
               AND order_line.released_at IS NULL
               AND product.supprime_le IS NULL
               AND product.status <> \'disponible\''
        );
        $vehicles->execute([':order_id' => $id]);
        $changedVehicleIds = array_map('intval', $vehicles->fetchAll(PDO::FETCH_COLUMN));

        foreach ($changedVehicleIds as $productId) {
            $this->pdo->prepare('UPDATE product SET status = \'disponible\' WHERE id = :id')
                ->execute([':id' => $productId]);
            $this->audit->record($actorId, 'product', $productId, 'updated');
        }
        $this->pdo->prepare(
            'UPDATE order_line
             SET released_at = strftime(\'%Y-%m-%dT%H:%M:%fZ\', \'now\')
             WHERE order_id = :order_id AND released_at IS NULL'
        )->execute([':order_id' => $id]);
        $this->hideOrderFromCustomer($id);
    }

    public function hideOrderFromCustomer(int $id): void
    {
        $this->pdo->prepare(
            'UPDATE "order"
             SET customer_hidden_at = COALESCE(customer_hidden_at, strftime(\'%Y-%m-%dT%H:%M:%fZ\', \'now\'))
             WHERE id = :id'
        )->execute([':id' => $id]);
    }

    /**
     * Libère un véhicule dans les réservations actives. Retourne les réservations qui n'ont plus
     * aucune voiture : leur statut doit alors être changé par le service.
     *
     * @return int[]
     */
    public function releaseVehicleReservations(int $productId): array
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

        $affectedOrders = $this->pdo->prepare(
            'SELECT o.id
             FROM "order" AS o
             WHERE o.supprime_le IS NULL
               AND o.customer_hidden_at IS NULL
               AND o.status IN (\'en_attente\', \'confirmee\', \'en_cours\')
               AND NOT EXISTS (
                   SELECT 1 FROM order_line
                   WHERE order_line.order_id = o.id AND order_line.released_at IS NULL
               )
               AND EXISTS (
                   SELECT 1 FROM order_line
                   WHERE order_line.order_id = o.id AND order_line.product_id = :product_id
               )'
        );
        $affectedOrders->execute([':product_id' => $productId]);

        return array_map('intval', $affectedOrders->fetchAll(PDO::FETCH_COLUMN));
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

    /**
     * Transaction BEGIN IMMEDIATE réutilisable : un appel imbriqué rejoint la transaction en cours.
     */
    public function immediateTransaction(callable $callback): mixed
    {
        if ($this->inImmediateTransaction) {
            return $callback();
        }
        $this->pdo->exec('BEGIN IMMEDIATE');
        $this->inImmediateTransaction = true;
        try {
            $result = $callback();
            $this->pdo->exec('COMMIT');

            return $result;
        } catch (\Throwable $exception) {
            $this->pdo->exec('ROLLBACK');
            throw $exception;
        } finally {
            $this->inImmediateTransaction = false;
        }
    }

    public function createCustomer(array $record, ?int $ownerId, ?int $actorId = null): int
    {
        return $this->transaction(function () use ($record, $ownerId, $actorId): int {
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
            $id = (int) $this->pdo->lastInsertId();
            $this->audit->record($actorId, 'customer', $id, 'created');

            return $id;
        });
    }

    public function createProduct(array $record, ?int $actorId = null): int
    {
        return $this->transaction(function () use ($record, $actorId): int {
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
            $id = (int) $this->pdo->lastInsertId();
            $this->audit->record($actorId, 'product', $id, 'created');

            return $id;
        });
    }

    public function createOrder(
        array $record,
        ?int $ownerId,
        callable $assertAvailable,
        ?int $actorId = null
    ): int {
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
                    (order_id, product_id, product_name_snapshot, quantity, unit_price_ariary)
                 VALUES (:order_id, :product_id, :name, :quantity, :price_ariary)'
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
                    ':price_ariary' => $product['price_per_day'],
                ]);
                $lineId = (int) $this->pdo->lastInsertId();
                foreach ($line['rental_option_ids'] as $optionId) {
                    $insertOption->execute([
                        ':line_id' => $lineId,
                        ':option_id' => $optionId,
                    ]);
                }
            }
            $this->audit->record($actorId, 'order', $orderId, 'created');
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

    public function updateCustomer(int $id, array $record, ?int $ownerId, ?int $actorId = null): bool
    {
        return $this->transaction(function () use ($id, $record, $ownerId, $actorId): bool {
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
            if ($statement->rowCount() !== 1) {
                return false;
            }
            $this->audit->record($actorId, 'customer', $id, 'updated');

            return true;
        });
    }

    public function updateProduct(int $id, array $record, ?int $actorId = null): bool
    {
        return $this->transaction(function () use ($id, $record, $actorId): bool {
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
            if ($statement->rowCount() !== 1) {
                return false;
            }
            $this->audit->record($actorId, 'product', $id, 'updated');

            return true;
        });
    }

    /**
     * Modifie les dates et les lieux d'une réservation (jamais le statut) dans une transaction : la
     * lecture de l'état actuel, le contrôle fait par $resolve et l'écriture ne peuvent pas être
     * séparés par une autre écriture. $resolve reçoit la réservation actuelle (avec ses lignes)
     * et retourne les nouvelles valeurs ; s'il lève une exception, rien n'est écrit.
     *
     * @param callable(array): array{pickup_date: string, return_date: string,
     *     pickup_location: string, return_location: string, audit?: bool} $resolve
     */
    public function updateOrder(int $id, ?int $ownerId, callable $resolve, ?int $actorId = null): bool
    {
        return $this->immediateTransaction(function () use ($id, $ownerId, $resolve, $actorId): bool {
            $current = $this->find('orders', $id, $ownerId);
            if ($current === null) {
                return false;
            }

            $changes = $resolve($current);
            $statement = $this->pdo->prepare(
                'UPDATE "order"
                 SET pickup_date = :pickup_date, return_date = :return_date,
                     pickup_location = :pickup_location, return_location = :return_location,
                     updated_at = strftime(\'%Y-%m-%dT%H:%M:%fZ\', \'now\')
                 WHERE id = :id AND supprime_le IS NULL'
            );
            $statement->execute([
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
                 SET total_ariary = (SELECT total_ariary FROM order_totals WHERE order_id = :order_id)
                 WHERE id = :id'
            )->execute([':order_id' => $id, ':id' => $id]);

            // Quand le statut change aussi, writeOrderStatus() journalise : pas de doublon.
            if ($changes['audit'] ?? true) {
                $this->audit->record($actorId, 'order', $id, 'updated');
            }

            return true;
        });
    }

    public function softDelete(string $entity, int $id, ?int $ownerId, ?int $actorId = null): bool
    {
        return $this->transaction(function () use ($entity, $id, $ownerId, $actorId): bool {
            $config = $this->queryConfig($entity);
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
                'UPDATE ' . $config['table'] . ' SET supprime_le = :deleted_at WHERE ' . implode(' AND ', $where)
            );
            $statement->execute($parameters);
            if ($statement->rowCount() !== 1) {
                return false;
            }
            $this->audit->record($actorId, $this->auditEntityType($entity), $id, 'soft_deleted');

            return true;
        });
    }

    public function restore(string $entity, int $id, ?int $ownerId, ?int $actorId = null): bool
    {
        return $this->transaction(function () use ($entity, $id, $ownerId, $actorId): bool {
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
            if ($statement->rowCount() !== 1) {
                return false;
            }
            $this->audit->record($actorId, $this->auditEntityType($entity), $id, 'restored');

            return true;
        });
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

    /**
     * Parents d'une réservation encore dans la corbeille : son client et/ou une de ses voitures.
     * Sert à refuser la restauration d'une réservation qui pointerait vers une fiche supprimée.
     *
     * @return array{customer: bool, vehicle: bool}
     */
    public function orderTrashedParents(int $orderId, ?int $ownerId): array
    {
        $sql = 'SELECT
                    EXISTS (
                        SELECT 1 FROM customer c
                        WHERE c.id = o.customer_id AND c.supprime_le IS NOT NULL'
                        . ($ownerId !== null ? ' AND c.user_id = :owner_id' : '') . '
                    ) AS customer_in_trash,
                    EXISTS (
                        SELECT 1 FROM order_line ol
                        JOIN product p ON p.id = ol.product_id
                        WHERE ol.order_id = o.id AND p.supprime_le IS NOT NULL
                    ) AS vehicle_in_trash
                FROM "order" o WHERE o.id = :id';
        $parameters = [':id' => $orderId];
        if ($ownerId !== null) {
            $parameters[':owner_id'] = $ownerId;
        }
        $statement = $this->pdo->prepare($sql);
        $statement->execute($parameters);
        $row = $statement->fetch();

        return [
            'customer' => $row !== false && (int) $row['customer_in_trash'] === 1,
            'vehicle' => $row !== false && (int) $row['vehicle_in_trash'] === 1,
        ];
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
                $this->audit->record($actorId, $this->auditEntityType($entity), $id, 'purge');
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

    private function auditEntityType(string $entity): string
    {
        return match ($entity) {
            'customers' => 'customer',
            'products' => 'product',
            'orders' => 'order',
            default => throw new \InvalidArgumentException('Type de fiche inconnu.'),
        };
    }

    /** « Stock bas » : une catégorie a strictement moins de N voitures disponibles. */
    public const LOW_STOCK_THRESHOLD = 2;

    /**
     * « Réservation en retard » : la date de retour est dépassée et la voiture n'est pas rendue
     * (statut en_cours). Même fragment SQL pour le compteur du tableau de bord et pour la liste
     * filtrée (?retard=1), afin que le chiffre affiché soit toujours égal au nombre de lignes.
     */
    private const LATE_ORDER_SQL = "o.status = 'en_cours' AND o.return_date < date('now')";

    /**
     * Alertes du tableau de bord, calculées par SQL (aucun tri ni comptage en PHP).
     *
     * @return array{
     *     low_stock: array{threshold: int, categories: list<array{category_id: int, category_name: string, available_count: int}>},
     *     late_orders: array{count: int}
     * }
     */
    public function dashboardAlerts(int $lowStockThreshold = self::LOW_STOCK_THRESHOLD): array
    {
        // Une seule requête GROUP BY category_id. Seules les catégories qui ont au moins une voiture
        // non supprimée sont examinées : une catégorie jamais proposée ne déclenche pas d'alerte.
        $stock = $this->pdo->prepare(
            'SELECT p.category_id,
                    cat.name AS category_name,
                    SUM(CASE WHEN p.status = \'disponible\' THEN 1 ELSE 0 END) AS available_count
             FROM product p
             JOIN category cat ON cat.id = p.category_id
             WHERE p.supprime_le IS NULL
             GROUP BY p.category_id, cat.name
             HAVING SUM(CASE WHEN p.status = \'disponible\' THEN 1 ELSE 0 END) < :threshold
             ORDER BY available_count ASC, cat.name COLLATE NOCASE'
        );
        $stock->bindValue(':threshold', $lowStockThreshold, PDO::PARAM_INT);
        $stock->execute();
        $categories = [];
        foreach ($stock->fetchAll() as $row) {
            $categories[] = [
                'category_id' => (int) $row['category_id'],
                'category_name' => (string) $row['category_name'],
                'available_count' => (int) $row['available_count'],
            ];
        }

        $where = ['o.supprime_le IS NULL'];
        $parameters = [];
        $this->applyOrderFilters($where, $parameters, ['retard' => '1'], null, false);
        $late = $this->pdo->prepare(
            'SELECT COUNT(*) FROM "order" o JOIN customer c ON c.id = o.customer_id WHERE '
            . implode(' AND ', $where)
        );
        $late->execute($parameters);

        return [
            'low_stock' => ['threshold' => $lowStockThreshold, 'categories' => $categories],
            'late_orders' => ['count' => (int) $late->fetchColumn()],
        ];
    }

    /**
     * Statistiques du tableau de bord, calculées avec les mêmes filtres que la liste.
     */
    public function dashboard(?int $ownerId, Period $period): array
    {
        $count = function (array $filters) use ($ownerId): array {
            $where = ['o.supprime_le IS NULL'];
            $parameters = [];
            $this->applyOrderFilters($where, $parameters, $filters, $ownerId, false);
            $statement = $this->pdo->prepare(
                'SELECT COUNT(*) AS order_count, COALESCE(SUM(o.total_ariary), 0) AS total_ariary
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
        $this->applyOrderFilters($where, $parameters, [
            'periode' => $period->key,
            'exclure_annulees' => '1',
        ], $ownerId, false);
        $daily = $this->pdo->prepare(
            'SELECT date(o.ordered_at) AS day, COALESCE(SUM(o.total_ariary), 0) AS revenue_ariary
             FROM "order" o JOIN customer c ON c.id = o.customer_id
             WHERE ' . implode(' AND ', $where) . '
             GROUP BY date(o.ordered_at)'
        );
        $daily->execute($parameters);
        $byDay = [];
        foreach ($daily->fetchAll() as $row) {
            $byDay[(string) $row['day']] = (int) $row['revenue_ariary'];
        }
        $series = [];
        foreach ($period->days() as $day) {
            $series[] = ['day' => $day, 'revenue_ariary' => $byDay[$day] ?? 0];
        }

        return [
            'summary' => [
                'today_count' => (int) $today['order_count'],
                'revenue_ariary' => (int) $revenue['total_ariary'],
                'pending_count' => (int) $pending['order_count'],
                'order_count' => (int) $all['order_count'],
            ],
            'daily' => $series,
        ];
    }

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
        if (is_string($status) && in_array($status, ['en_attente', 'confirmee', 'en_cours', 'terminee', 'annulee'], true)) {
            $where[] = 'o.status = :status';
            $parameters[':status'] = $status;
        }
        $query = trim(is_string($filters['q'] ?? null) ? $filters['q'] : '');
        if ($query !== '') {
            $where[] = '(o.reference LIKE :search_reference OR c.name LIKE :search_customer)';
            $parameters[':search_reference'] = '%' . $query . '%';
            $parameters[':search_customer'] = '%' . $query . '%';
        }
        if (($filters['exclure_annulees'] ?? $filters['exclude_cancelled'] ?? null) === '1') {
            $where[] = 'o.status <> \'annulee\'';
        }
        if (($filters['retard'] ?? null) === '1') {
            $where[] = self::LATE_ORDER_SQL;
        }
        $period = Period::forList($filters['periode'] ?? null);
        if ($period !== null) {
            $where[] = 'o.ordered_at >= :period_from AND o.ordered_at < :period_to';
            $parameters[':period_from'] = $period->from . 'T00:00:00Z';
            $parameters[':period_to'] = (new \DateTimeImmutable($period->to, new \DateTimeZone('UTC')))
                ->modify('+1 day')
                ->format('Y-m-d\T00:00:00\Z');
        }
        foreach (['from', 'to'] as $key) {
            $date = $filters[$key] ?? '';
            if ($date === '') {
                continue;
            }
            if (!is_string($date) || !$this->isIsoDate($date)) {
                throw new \InvalidArgumentException('Période de réservation invalide.');
            }
            if ($key === 'from') {
                $where[] = 'o.ordered_at >= :date_from';
                $parameters[':date_from'] = $date . 'T00:00:00Z';
            } else {
                $where[] = 'o.ordered_at < :date_to';
                $parameters[':date_to'] = (new \DateTimeImmutable($date, new \DateTimeZone('UTC')))
                    ->modify('+1 day')
                    ->format('Y-m-d\T00:00:00\Z');
            }
        }
    }
    private function isIsoDate(string $date): bool
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date, new \DateTimeZone('UTC'));
        $errors = \DateTimeImmutable::getLastErrors();
        return $parsed !== false
            && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
            && $parsed->format('Y-m-d') === $date;
    }
    private function orderLines(int $orderId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT line.product_id, line.product_name_snapshot AS name,
                    line.quantity, line.unit_price_ariary, line.released_at,
                    COALESCE((
                        SELECT GROUP_CONCAT(rental.name, \', \')
                        FROM order_line_rental_option AS selected
                        JOIN rental_option AS rental ON rental.id = selected.rental_option_id
                        WHERE selected.order_line_id = line.id
                    ), \'\') AS rental_options,
                    COALESCE((
                        SELECT SUM(
                            CASE rental.billing_mode
                                WHEN \'per_day\' THEN rental.price_ariary
                                    * CAST(julianday(reservation.return_date)
                                        - julianday(reservation.pickup_date) AS INTEGER)
                                ELSE rental.price_ariary
                            END
                        )
                        FROM order_line_rental_option AS selected
                        JOIN rental_option AS rental ON rental.id = selected.rental_option_id
                        WHERE selected.order_line_id = line.id
                    ), 0) AS options_total_ariary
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
                'sort' => [
                    'id' => 'c.id',
                    'name' => 'c.name COLLATE NOCASE',
                    'email' => 'c.email COLLATE NOCASE',
                    'phone' => 'c.phone COLLATE NOCASE',
                    'address' => 'c.address COLLATE NOCASE',
                    'created_at' => 'c.created_at',
                ],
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
                    'name' => ['p.brand COLLATE NOCASE', 'p.model COLLATE NOCASE'],
                    'category' => 'cat.name COLLATE NOCASE',
                    'plate_number' => 'p.plate_number',
                    'price_per_day' => 'p.price_per_day',
                    'status' => 'p.status',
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
                    o.ordered_at, o.total_ariary, o.created_at, o.supprime_le',
                'search' => ['o.reference', 'c.name'],
                'sort' => [
                    'id' => 'o.id',
                    'reference' => 'o.reference',
                    'customer_name' => 'c.name COLLATE NOCASE',
                    'status' => 'o.status',
                    'ordered_at' => 'o.ordered_at',
                    'total_ariary' => 'o.total_ariary',
                    'created_at' => 'o.ordered_at',
                ],
            ],
        ];

        if (!isset($configs[$entity])) {
            throw new \InvalidArgumentException('Type de fiche inconnu.');
        }

        return $configs[$entity];
    }
}
