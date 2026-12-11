<?php

declare(strict_types=1);

namespace Vroum\Support;

use RuntimeException;

final class View
{
    public static function render(string $template, array $data = []): void
    {
        require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'lang' . DIRECTORY_SEPARATOR . 'bootstrap.php';
        $viewPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'Views' . DIRECTORY_SEPARATOR
            . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $template) . '.php';
        if (!is_file($viewPath)) {
            throw new RuntimeException('Vue introuvable : ' . $template);
        }

        $data += [
            'csrfToken' => Csrf::token(),
            'currentUser' => $_SESSION['current_user'] ?? null,
            'flash' => FlashMessage::consume(),
        ];
        $data['breadcrumbs'] ??= self::breadcrumbs($template, $data);
        if (
            is_array($data['flash'])
            && $data['flash']['type'] === 'error'
            && isset($data['error'])
        ) {
            $data['flash'] = null;
        }

        extract($data, EXTR_SKIP);
        ob_start();
        try {
            require $viewPath;
        } catch (\Throwable $exception) {
            ob_end_clean();
            throw $exception;
        }
        $content = ob_get_clean();

        require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'Views' . DIRECTORY_SEPARATOR . 'layout.php';
    }

    public static function escape(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** @return list<array{label:string,url?:string}> */
    private static function breadcrumbs(string $template, array $data): array
    {
        $currentUser = $data['currentUser'] ?? $_SESSION['current_user'] ?? null;
        $homeUrl = is_array($currentUser) && ($currentUser['role'] ?? null) !== 'visiteur'
            ? '/accueil'
            : '/catalogue';
        $home = ['label' => 'Accueil', 'url' => $homeUrl];
        $entity = $data['entity'] ?? null;
        $entityLabels = [
            'customers' => ['Client', 'Clients', '/clients'],
            'products' => ['Voiture', 'Voitures', '/produits'],
            'orders' => ['Réservation', 'Réservations', '/commandes'],
        ];
        if (isset($entityLabels[$entity])) {
            [$singular, $plural, $listUrl] = $entityLabels[$entity];
            $isDetail = $template === 'records/show';
            $label = $singular;
            if ($isDetail && is_array($data['record'] ?? null)) {
                $record = $data['record'];
                $label = match ($entity) {
                    'customers' => (string) ($record['name'] ?? $singular),
                    'products' => trim((string) ($record['brand'] ?? '') . ' ' . (string) ($record['model'] ?? '')),
                    default => $singular . ' ' . (string) ($record['reference'] ?? ''),
                };
            } elseif ($template === 'records/form') {
                $label = (string) ($data['title'] ?? $singular);
            } elseif ($template === 'records/vehicle_detail' && is_array($data['vehicle'] ?? null)) {
                $vehicle = $data['vehicle'];
                $label = trim((string) ($vehicle['brand'] ?? '') . ' ' . (string) ($vehicle['model'] ?? ''));
                $listUrl = '/catalogue';
                $plural = 'Voitures';
            }

            return [$home, ['label' => $plural, 'url' => $listUrl], ['label' => $label]];
        }

        $path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?: '';
        if ($template === 'records/vehicle_detail') {
            $vehicle = $data['vehicle'] ?? [];
            $catalogUrl = $homeUrl === '/accueil' ? '/accueil' : '/catalogue';
            return [
                ['label' => 'Accueil', 'url' => $catalogUrl],
                ['label' => 'Voitures', 'url' => $catalogUrl],
                ['label' => trim((string) ($vehicle['brand'] ?? '') . ' ' . (string) ($vehicle['model'] ?? ''))],
            ];
        }

        $section = match (true) {
            str_starts_with($path, '/profil') => ['Mon compte', '/profil'],
            str_starts_with($path, '/admin') => ['Administration', '/admin/utilisateurs'],
            str_starts_with($path, '/forgot-password'), str_starts_with($path, '/reset-password') => ['Mot de passe', '/forgot-password'],
            str_starts_with($path, '/register') => ['Créer un compte', '/register'],
            str_starts_with($path, '/login') => ['Connexion', '/login'],
            str_starts_with($path, '/verifier-email') => ['Vérification e-mail', '/login'],
            str_starts_with($path, '/commandes') => ['Réservations', '/commandes'],
            str_starts_with($path, '/clients') => ['Clients', '/clients'],
            str_starts_with($path, '/produits') => ['Véhicules', '/produits'],
            default => [null, null],
        };
        if ($section[0] !== null) {
            $last = (string) ($data['title'] ?? $section[0]);
            return [$home, ['label' => $section[0], 'url' => $section[1]], ['label' => $last]];
        }

        return [];
    }

    public static function productImage(array $product): string
    {
        $id = filter_var($product['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            return '/images/cars/placeholder.png';
        }

        $imagePath = $product['image_path'] ?? null;

        return self::vehicleImagePath((int) $id, is_string($imagePath) ? $imagePath : null);
    }

    public static function vehicleImagePath(int $id, ?string $imagePath = null): string
    {
        if ($id < 1) {
            return '/images/cars/placeholder.png';
        }

        $defaultImagePath = '/images/cars/' . $id . '.png';
        if ($imagePath !== null && $imagePath !== '' && $imagePath !== $defaultImagePath) {
            return $imagePath;
        }

        $imageFile = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'public'
            . DIRECTORY_SEPARATOR . 'images' . DIRECTORY_SEPARATOR . 'cars'
            . DIRECTORY_SEPARATOR . $id . '.png';

        return is_file($imageFile) ? $defaultImagePath : '/images/cars/placeholder.png';
    }
}
