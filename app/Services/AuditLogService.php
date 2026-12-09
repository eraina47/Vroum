<?php

declare(strict_types=1);

namespace Vroum\Services;

use PDO;
use InvalidArgumentException;

final class AuditLogService
{
    private const ALLOWED_ROLES = ['visiteur', 'utilisateur', 'gestionnaire', 'administrateur'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function record(
        ?int $actorId,
        string $entityType,
        int $entityId,
        string $action,
        array $details = []
    ): void {
        foreach ($details as $key => $value) {
            if (!in_array($key, ['role_from', 'role_to'], true)
                || !is_string($value)
                || !in_array($value, self::ALLOWED_ROLES, true)
            ) {
                throw new InvalidArgumentException('Détails d’audit non autorisés.');
            }
        }

        $statement = $this->pdo->prepare(
            'INSERT INTO audit_log (actor_id, entity_type, entity_id, action, details)
             VALUES (:actor_id, :entity_type, :entity_id, :action, :details)'
        );
        $statement->execute([
            ':actor_id' => $actorId,
            ':entity_type' => $entityType,
            ':entity_id' => $entityId,
            ':action' => $action,
            ':details' => $details === [] ? null : json_encode($details, JSON_THROW_ON_ERROR),
        ]);
    }

    public function search(array $filters, int $page, int $pageSize = 25): array
    {
        $pageSize = max(1, min(100, $pageSize));
        $page = max(1, min(100000, $page));
        $where = [];
        $parameters = [];
        if (isset($filters['user_id'])) {
            $where[] = 'log.actor_id = :user_id';
            $parameters[':user_id'] = (int) $filters['user_id'];
        }
        if (isset($filters['action'])) {
            $where[] = 'log.action = :action';
            $parameters[':action'] = $filters['action'];
        }
        if (isset($filters['from'])) {
            $where[] = 'log.created_at >= :from_date';
            $parameters[':from_date'] = $filters['from'] . 'T00:00:00';
        }
        if (isset($filters['to'])) {
            $where[] = 'log.created_at < :to_date';
            $parameters[':to_date'] = (new \DateTimeImmutable($filters['to']))
                ->modify('+1 day')
                ->format('Y-m-d\T00:00:00');
        }
        $whereSql = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);

        $count = $this->pdo->prepare('SELECT COUNT(*) FROM audit_log AS log' . $whereSql);
        $count->execute($parameters);
        $total = (int) $count->fetchColumn();
        $pages = max(1, (int) ceil($total / $pageSize));
        $page = max(1, min($pages, $page));
        $offset = ($page - 1) * $pageSize;

        $statement = $this->pdo->prepare(
            'SELECT log.id, log.actor_id, actor.display_name AS actor_name,
                    log.entity_type, log.entity_id, log.action, log.details, log.created_at
             FROM audit_log AS log
             LEFT JOIN "user" AS actor ON actor.id = log.actor_id'
            . $whereSql
            . ' ORDER BY log.created_at DESC, log.id DESC
               LIMIT :limit OFFSET :offset'
        );
        foreach ($parameters as $key => $value) {
            $statement->bindValue($key, $value);
        }
        $statement->bindValue(':limit', $pageSize, PDO::PARAM_INT);
        $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
        $statement->execute();

        return [
            'entries' => $statement->fetchAll(),
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
        ];
    }

    public function users(): array
    {
        return $this->pdo->query(
            'SELECT id, display_name, email FROM "user" ORDER BY display_name COLLATE NOCASE, id'
        )->fetchAll();
    }

    public static function actions(): array
    {
        return [
            'login_success',
            'login_failed',
            'created',
            'updated',
            'soft_deleted',
            'restored',
            'purge',
            'role_changed',
            'password_changed',
        ];
    }
}
