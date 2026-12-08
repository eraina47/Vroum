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
        require $viewPath;
        $content = ob_get_clean();

        require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'Views' . DIRECTORY_SEPARATOR . 'layout.php';
    }

    public static function escape(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function productImage(array $product): string
    {
        $imagePath = $product['image_path'] ?? null;
        if (
            !is_string($imagePath)
            || preg_match('~^/images/cars/[0-9]+\.png$~D', $imagePath) !== 1
        ) {
            return '/images/cars/placeholder.png';
        }

        $imageFile = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR
            . str_replace('/', DIRECTORY_SEPARATOR, ltrim($imagePath, '/'));

        return is_file($imageFile) ? $imagePath : '/images/cars/placeholder.png';
    }
}
