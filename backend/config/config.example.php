<?php

return [
    'db' => [
        'host' => 'localhost',
        'name' => 'watchbaer',
        'user' => 'watchbaer',
        'pass' => 'changeme',
    ],
    'tmdb' => [
        // API key (v3 auth) from https://www.themoviedb.org/settings/api
        'api_key' => '',
    ],
    'app' => [
        // generate with: php -r "echo password_hash('your-password', PASSWORD_BCRYPT), PHP_EOL;"
        'password_hash' => '',
    ],
    'cron' => [
        // Timezone for the night window in NightlySyncJob (see backend/cron.php). The
        // host's own PHP default (php.ini date.timezone) isn't known from outside and
        // doesn't have to match "your" night -- so set it explicitly here.
        // PHP timezone list: https://www.php.net/manual/en/timezones.php
        'timezone' => 'Europe/Berlin',
    ],
];
