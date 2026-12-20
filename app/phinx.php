<?php

declare(strict_types=1);

require_once __DIR__ . '/vendor/autoload.php';
$db = \App\Database::settings();

return [
    'paths' => ['migrations' => __DIR__ . '/db/migrations', 'seeds' => __DIR__ . '/db/seeds'],
    'environments' => [
        'default_migration_table' => 'phinxlog',
        'default_environment' => 'development',
        'development' => [
            'adapter' => 'pgsql', 'host' => $db['host'], 'name' => $db['name'],
            'user' => $db['user'], 'pass' => $db['password'], 'port' => $db['port'],
            'charset' => 'utf8',
        ],
    ],
    'version_order' => 'creation',
];
