<?php

declare(strict_types=1);

namespace Vroum\Support;

final class FlashMessage
{
    public static function set(string $type, string $message): void
    {
        if (!in_array($type, ['success', 'error', 'warning', 'info'], true)) {
            throw new \InvalidArgumentException('Type de message temporaire invalide.');
        }

        $_SESSION['_flash'] = ['type' => $type, 'message' => $message];
    }

    public static function consume(): ?array
    {
        $flash = $_SESSION['_flash'] ?? null;
        unset($_SESSION['_flash']);

        return is_array($flash)
            && is_string($flash['type'] ?? null)
            && is_string($flash['message'] ?? null)
            ? $flash
            : null;
    }
}
