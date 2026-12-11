<?php

declare(strict_types=1);

namespace Vroum\Support;

/** Règles de transition des statuts d'une réservation (seule source de vérité). */
final class OrderStatusRules
{
    private const TRANSITIONS = [
        'en_attente' => ['confirmee', 'annulee'],
        'confirmee' => ['en_cours', 'annulee'],
        'en_cours' => ['terminee'],
        'terminee' => [],
        'annulee' => [],
    ];

    /** Statuts que ce rôle peut choisir depuis $from (la propriété de la réservation est vérifiée à part). */
    public static function reachable(string $from, ?string $role): array
    {
        if (Permissions::canAccessAllRecords($role)) {
            return self::TRANSITIONS[$from] ?? [];
        }

        return $role === 'utilisateur' && $from === 'en_attente' ? ['annulee'] : [];
    }

    /**
     * @throws FieldValidationException si la transition n'existe pas
     * @throws ForbiddenStatusChangeException si le rôle n'a pas le droit de la faire
     */
    public static function assertAllowed(string $from, mixed $to, ?string $role): void
    {
        if (is_string($to) && in_array($to, self::reachable($from, $role), true)) {
            return;
        }
        if (!Permissions::canAccessAllRecords($role)) {
            throw new ForbiddenStatusChangeException('Vous ne pouvez pas effectuer ce changement de statut.');
        }
        if (!is_string($to) || !array_key_exists($to, self::TRANSITIONS)) {
            throw new FieldValidationException('status', 'Choisissez un statut de commande valide.');
        }
        throw new FieldValidationException(
            'status',
            'Transition de statut interdite : ' . $from . ' -> ' . $to . '.'
        );
    }
}
