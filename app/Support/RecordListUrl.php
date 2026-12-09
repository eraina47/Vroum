<?php

declare(strict_types=1);

namespace Vroum\Support;

use InvalidArgumentException;

final class RecordListUrl
{
    private const DEFINITIONS = [
        'customers' => ['prefix' => '/clients', 'keys' => ['q', 'sort', 'direction', 'page']],
        'products' => [
            'prefix' => '/produits',
            'keys' => ['q', 'status', 'category', 'sort', 'direction', 'page'],
        ],
        'orders' => [
            'prefix' => '/commandes',
            'keys' => [
                'q', 'status', 'from', 'to', 'exclude_cancelled', 'exclure_annulees',
                'periode', 'sort', 'direction', 'page',
            ],
        ],
    ];

    public static function build(string $entity, array $parameters, ?string $path = null): string
    {
        $definition = self::definition($entity);
        $path ??= $definition['prefix'];
        if ($path !== $definition['prefix'] && !($entity === 'orders' && $path === '/commandes/historique')) {
            throw new InvalidArgumentException('Chemin de liste invalide.');
        }
        $query = self::parameters($entity, $parameters);

        return $path . ($query === [] ? '' : '?' . http_build_query($query));
    }

    public static function fromReturn(string $entity, mixed $candidate): string
    {
        $definition = self::definition($entity);
        $default = $definition['prefix'];
        if (!is_string($candidate)) {
            return $default;
        }
        $parts = parse_url($candidate);
        if (
            !is_array($parts)
            || isset($parts['scheme'])
            || isset($parts['host'])
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['fragment'])
        ) {
            return $default;
        }

        $path = $parts['path'] ?? '';
        if ($entity === 'orders' && $path === '/commandes/historique') {
            $query = [];
            parse_str($parts['query'] ?? '', $query);

            return self::build($entity, $query, $path);
        }
        if ($path !== $default) {
            return $default;
        }

        $query = [];
        parse_str($parts['query'] ?? '', $query);

        return self::build($entity, $query);
    }

    public static function detailUrl(
        string $entity,
        int $recordId,
        array $parameters,
        ?string $listPath = null
    ): string {
        $base = self::definition($entity)['prefix'] . '/' . $recordId;
        $returnUrl = self::build($entity, $parameters, $listPath);

        return $returnUrl === self::definition($entity)['prefix']
            ? $base
            : $base . '?return=' . rawurlencode($returnUrl);
    }

    private static function parameters(string $entity, array $parameters): array
    {
        $allowed = self::definition($entity)['keys'];
        $result = [];
        foreach ($allowed as $key) {
            if (isset($parameters[$key]) && is_scalar($parameters[$key])) {
                $result[$key] = (string) $parameters[$key];
            }
        }

        return $result;
    }

    private static function definition(string $entity): array
    {
        if (!isset(self::DEFINITIONS[$entity])) {
            throw new InvalidArgumentException('Type de liste inconnu.');
        }

        return self::DEFINITIONS[$entity];
    }
}
