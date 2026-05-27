<?php

declare(strict_types=1);

namespace App\Helpers;

use Medoo\Medoo;

class DbFactory
{
    private static ?Medoo $instance = null;

    public static function create(array $config): Medoo
    {
        if (self::$instance === null) {
            self::$instance = new Medoo([
                'type'     => 'mysql',
                'host'     => $config['db']['host'],
                'port'     => $config['db']['port'],
                'database' => $config['db']['database'],
                'username' => $config['db']['username'],
                'password' => $config['db']['password'],
                'charset'  => $config['db']['charset'],
                'option'   => [
                    \PDO::ATTR_ERRMODE            => \PDO::ERRMODE_EXCEPTION,
                    \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
                    \PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci",
                ],
            ]);
        }
        return self::$instance;
    }

    public static function getInstance(): Medoo
    {
        if (self::$instance === null) {
            throw new \RuntimeException('DbFactory::create() を先に呼び出してください。');
        }
        return self::$instance;
    }
}
