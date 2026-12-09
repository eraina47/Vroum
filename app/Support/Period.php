<?php

declare(strict_types=1);

namespace Vroum\Support;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Période de filtrage des réservations (tableau de bord ET liste).
 *
 * Les valeurs acceptées viennent d'une liste blanche : toute autre valeur est ignorée.
 * Les dates sont calculées en UTC, comme ordered_at (stocké en UTC par SQLite).
 */
final class Period
{
    public const DEFAULT = '7j';

    /** Périodes proposées par le tableau de bord. */
    public const DASHBOARD_KEYS = ['7j', '30j', 'mois'];

    private const LABELS = [
        'jour' => 'Aujourd’hui',
        '7j' => '7 derniers jours',
        '30j' => '30 derniers jours',
        'mois' => 'Mois en cours',
    ];

    private function __construct(
        public readonly string $key,
        public readonly string $from,
        public readonly string $to
    ) {
    }

    /** Tableau de bord : liste blanche 7j / 30j / mois, 7j par défaut. */
    public static function forDashboard(mixed $value, ?DateTimeImmutable $now = null): self
    {
        $key = is_string($value) && in_array($value, self::DASHBOARD_KEYS, true) ? $value : self::DEFAULT;

        return self::build($key, $now);
    }

    /** Liste des réservations : liste blanche jour / 7j / 30j / mois, null si absent ou invalide. */
    public static function forList(mixed $value, ?DateTimeImmutable $now = null): ?self
    {
        if (!is_string($value) || !array_key_exists($value, self::LABELS)) {
            return null;
        }

        return self::build($value, $now);
    }

    /** Aujourd'hui (UTC) : sert aux réservations du jour. */
    public static function today(?DateTimeImmutable $now = null): self
    {
        return self::build('jour', $now);
    }

    public function label(): string
    {
        return self::LABELS[$this->key];
    }

    /** @return list<string> chaque jour de la période, au format Y-m-d. */
    public function days(): array
    {
        $days = [];
        $cursor = new DateTimeImmutable($this->from, new DateTimeZone('UTC'));
        $end = new DateTimeImmutable($this->to, new DateTimeZone('UTC'));
        while ($cursor <= $end) {
            $days[] = $cursor->format('Y-m-d');
            $cursor = $cursor->modify('+1 day');
        }

        return $days;
    }

    /** @return array<string, string> clé => libellé des périodes du tableau de bord. */
    public static function dashboardOptions(): array
    {
        return array_intersect_key(self::LABELS, array_flip(self::DASHBOARD_KEYS));
    }

    private static function build(string $key, ?DateTimeImmutable $now): self
    {
        $today = ($now ?? new DateTimeImmutable('now', new DateTimeZone('UTC')))
            ->setTimezone(new DateTimeZone('UTC'))
            ->setTime(0, 0);
        $from = match ($key) {
            '7j' => $today->modify('-6 days'),
            '30j' => $today->modify('-29 days'),
            'mois' => $today->modify('first day of this month'),
            default => $today,
        };

        return new self($key, $from->format('Y-m-d'), $today->format('Y-m-d'));
    }
}
