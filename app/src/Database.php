<?php

declare(strict_types=1);

namespace App;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use PDO;

final class Database
{
    private static ?Capsule $capsule = null;

    public static function settings(): array
    {
        return EncryptedConfig::databaseSettings() ?? [
            'host' => getenv('DB_HOST') ?: 'postgres',
            'port' => getenv('DB_PORT') ?: '5432',
            'name' => getenv('DB_NAME') ?: 'app',
            'user' => getenv('DB_USER') ?: 'app',
            'password' => getenv('DB_PASSWORD') ?: '',
        ];
    }

    public static function bootEloquent(): void
    {
        if (self::$capsule !== null) {
            return;
        }
        $db = self::settings();
        $capsule = new Capsule();
        $capsule->addConnection([
            'driver' => 'pgsql', 'host' => $db['host'], 'port' => $db['port'],
            'database' => $db['name'], 'username' => $db['user'], 'password' => $db['password'],
            'charset' => 'utf8', 'prefix' => '', 'search_path' => 'public',
            'timezone' => 'UTC',
            'options' => [PDO::ATTR_TIMEOUT => 3, PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        ]);
        $capsule->setAsGlobal();
        $capsule->bootEloquent();
        self::$capsule = $capsule;
    }

    public static function connection(): Connection
    {
        self::bootEloquent();
        return self::$capsule->getConnection();
    }

    public static function connect(): PDO
    {
        return self::connection()->getPdo();
    }

    public static function setConnectionForTests(PDO $pdo): void
    {
        $capsule = new Capsule();
        $capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        $capsule->getConnection()->setPdo($pdo);
        $capsule->setAsGlobal();
        $capsule->bootEloquent();
        self::$capsule = $capsule;
    }

    public static function resetConnectionForTests(): void
    {
        self::$capsule = null;
        Model::unsetConnectionResolver();
    }
}
