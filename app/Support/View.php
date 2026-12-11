<?php

declare(strict_types=1);

namespace Vroum\Support;

use RuntimeException;

final class View
{
    public static function render(string $template, array $data = []): void
    {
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
