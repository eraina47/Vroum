<?php
declare(strict_types=1);

if (!function_exists('t')) {
    function t(string $key): string
    {
        static $translations = [];
        $locale = $_SESSION['current_user']['locale'] ?? 'fr';
        if (!in_array($locale, ['fr', 'en'], true)) $locale = 'fr';
        if (!isset($translations[$locale])) {
            $translations[$locale] = require __DIR__ . DIRECTORY_SEPARATOR . $locale . '.php';
        }
        $french = $translations['fr'] ??= require __DIR__ . DIRECTORY_SEPARATOR . 'fr.php';
        return $translations[$locale][$key] ?? $french[$key] ?? $key;
    }
}
