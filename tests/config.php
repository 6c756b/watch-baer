<?php

// Configuration of the backend during the tests, see WATCHBAER_CONFIG in playwright.config.ts.
$file = __DIR__ . '/.tmp/config.json';
$changes = is_file($file) ? json_decode((string) file_get_contents($file), true) : [];

return [
    'db' => ['host' => '127.0.0.1;port=3399', 'name' => 'watchbaer_test', 'user' => 'root', 'pass' => ''],
    'tmdb' => ['api_key' => 'test', 'api_base' => 'http://127.0.0.1:8092'],
    'app' => [
        // "test", or "changed" after configure({ passwordChanged: true })
        'password_hash' => ($changes['passwordChanged'] ?? false)
            ? '$2y$04$vG4tj.uINfW197Bjd0SCTOI0KEXFVFSkMxwvu.T3rQ8o/6ZFIoMtm'
            : '$2y$04$Dlek/kNgcfk74sI1CtbAleZOa3ZxxHpDSEnlnCdVSjO51Rm4EUbU.',
    ],
    'cron' => ['timezone' => $changes['timezone'] ?? 'UTC'],
];
