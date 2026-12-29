<?php

use Illuminate\Support\Str;

$sagansaDriver = env('DB_SAGANSA_DRIVER', 'mysql');
$sagansaUserDriver = env('DB_SAGANSA_USER_DRIVER', 'mysql');
$evDriver = env('DB_EV_DRIVER', 'mysql');

return [

    /*
    |--------------------------------------------------------------------------
    | Default Database Connection Name
    |--------------------------------------------------------------------------
    |
    | Here you may specify which of the database connections below you wish
    | to use as your default connection for database operations. This is
    | the connection which will be utilized unless another connection
    | is explicitly specified when you execute a query / statement.
    |
    */

    'default' => env('DB_CONNECTION', 'sagansa'),

    /*
    |--------------------------------------------------------------------------
    | Database Connections
    |--------------------------------------------------------------------------
    |
    | Below are all of the database connections defined for your application.
    | An example configuration is provided for each database system which
    | is supported by Laravel. You're free to add / remove connections.
    |
    */

    'connections' => [

        'sqlite' => [
            'driver' => 'sqlite',
            'url' => env('DB_URL'),
            'database' => env('DB_DATABASE', database_path('database.sqlite')),
            'prefix' => '',
            'foreign_key_constraints' => env('DB_FOREIGN_KEYS', true),
            'busy_timeout' => null,
            'journal_mode' => null,
            'synchronous' => null,
        ],

        'mysql' => [
            'driver' => 'mysql',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '3306'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => env('DB_CHARSET', 'utf8mb4'),
            'collation' => env('DB_COLLATION', 'utf8mb4_unicode_ci'),
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => false,
            'engine' => null,
            'options' => extension_loaded('pdo_mysql') ? array_filter([
                (PHP_VERSION_ID >= 80500 ? \Pdo\Mysql::ATTR_SSL_CA : \PDO::MYSQL_ATTR_SSL_CA) => env('MYSQL_ATTR_SSL_CA'),
                // Koneksi persisten (REVISI 2026-12-29): tiap worker FPM memakai
                // ulang SATU koneksi MySQL — jumlah connect() baru runtuh, tidak
                // lagi menumbuk limit koneksi/detik shared hosting (insiden
                // EPERM 2026-12-29). Toggle via env; false = perilaku lama.
                // Risiko: koneksi idle terbunuh wait_timeout → sesekali "server
                // has gone away" — pantau log; kembalikan false bila marak.
                \PDO::ATTR_PERSISTENT => (bool) env('DB_PERSISTENT', false),
            ]) : [],
        ],

        'sagansa' => [
            'driver' => $sagansaDriver,
            'url' => env('DB_SAGANSA_URL', env('DB_URL')),
            'host' => env('DB_SAGANSA_HOST', '127.0.0.1'),
            'port' => env('DB_SAGANSA_PORT', '3306'),
            'database' => env(
                'DB_SAGANSA_DATABASE',
                $sagansaDriver === 'sqlite' ? database_path('database.sqlite') : 'sagansa'
            ),
            'username' => env('DB_SAGANSA_USERNAME', env('DB_USERNAME', 'root')),
            'password' => env('DB_SAGANSA_PASSWORD', env('DB_PASSWORD', 'root')),
            'charset' => env('DB_SAGANSA_CHARSET', env('DB_CHARSET', 'utf8mb4')),
            'collation' => env('DB_SAGANSA_COLLATION', env('DB_COLLATION', 'utf8mb4_unicode_ci')),
            'prefix' => env('DB_SAGANSA_PREFIX', ''),
            'prefix_indexes' => true,
            'strict' => false,
            'engine' => null,
            'options' => ($sagansaDriver === 'mysql' && extension_loaded('pdo_mysql')) ? array_filter([
                (PHP_VERSION_ID >= 80500 ? \Pdo\Mysql::ATTR_SSL_CA : \PDO::MYSQL_ATTR_SSL_CA) => env('DB_SAGANSA_SSL_CA', env('MYSQL_ATTR_SSL_CA')),
            ]) : [],
        ],

        'sagansa_user' => [
            'driver' => $sagansaUserDriver,
            'url' => env('DB_SAGANSA_USER_URL', env('DB_URL')),
            'host' => env('DB_SAGANSA_USER_HOST', env('DB_HOST', '127.0.0.1')),
            'port' => env('DB_SAGANSA_USER_PORT', env('DB_PORT', '3306')),
            'database' => env(
                'DB_SAGANSA_USER_DATABASE',
                $sagansaUserDriver === 'sqlite' ? database_path('database.sqlite') : 'sagansa_user'
            ),
            'username' => env('DB_SAGANSA_USER_USERNAME', env('DB_USERNAME', 'root')),
            'password' => env('DB_SAGANSA_USER_PASSWORD', env('DB_PASSWORD', 'root')),
            'charset' => env('DB_SAGANSA_USER_CHARSET', env('DB_CHARSET', 'utf8mb4')),
            'collation' => env('DB_SAGANSA_USER_COLLATION', env('DB_COLLATION', 'utf8mb4_unicode_ci')),
            'prefix' => env('DB_SAGANSA_USER_PREFIX', ''),
            'prefix_indexes' => true,
            'strict' => false,
            'engine' => null,
            'options' => ($sagansaUserDriver === 'mysql' && extension_loaded('pdo_mysql')) ? array_filter([
                (PHP_VERSION_ID >= 80500 ? \Pdo\Mysql::ATTR_SSL_CA : \PDO::MYSQL_ATTR_SSL_CA) => env('DB_SAGANSA_USER_SSL_CA', env('MYSQL_ATTR_SSL_CA')),
            ]) : [],
        ],

        'ev' => [
            'driver' => $evDriver,
            'url' => env('DB_EV_URL', env('DB_URL')),
            'host' => env('DB_EV_HOST', env('DB_SAGANSA_HOST', '127.0.0.1')),
            'port' => env('DB_EV_PORT', env('DB_SAGANSA_PORT', '3306')),
            'database' => env(
                'DB_EV_DATABASE',
                $evDriver === 'sqlite' ? database_path('database.sqlite') : env('DB_SAGANSA_DATABASE', 'sagansa_ev')
            ),
            'username' => env('DB_EV_USERNAME', env('DB_SAGANSA_USERNAME', 'root')),
            'password' => env('DB_EV_PASSWORD', env('DB_SAGANSA_PASSWORD', 'root')),
            'charset' => env('DB_CHARSET', 'utf8mb4'),
            'collation' => env('DB_COLLATION', 'utf8mb4_unicode_ci'),
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => false,
            'engine' => null,
            'options' => ($evDriver === 'mysql' && extension_loaded('pdo_mysql')) ? array_filter([
                (PHP_VERSION_ID >= 80500 ? \Pdo\Mysql::ATTR_SSL_CA : \PDO::MYSQL_ATTR_SSL_CA) => env('MYSQL_ATTR_SSL_CA'),
            ]) : [],
        ],

        'mariadb' => [
            'driver' => 'mariadb',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '3306'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => env('DB_CHARSET', 'utf8mb4'),
            'collation' => env('DB_COLLATION', 'utf8mb4_unicode_ci'),
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
            'options' => extension_loaded('pdo_mysql') ? array_filter([
                (PHP_VERSION_ID >= 80500 ? \Pdo\Mysql::ATTR_SSL_CA : \PDO::MYSQL_ATTR_SSL_CA) => env('MYSQL_ATTR_SSL_CA'),
            ]) : [],
        ],

        'pgsql' => [
            'driver' => 'pgsql',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '5432'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'charset' => env('DB_CHARSET', 'utf8'),
            'prefix' => '',
            'prefix_indexes' => true,
            'search_path' => 'public',
            'sslmode' => 'prefer',
        ],

        'sqlsrv' => [
            'driver' => 'sqlsrv',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', 'localhost'),
            'port' => env('DB_PORT', '1433'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'charset' => env('DB_CHARSET', 'utf8'),
            'prefix' => '',
            'prefix_indexes' => true,
            // 'encrypt' => env('DB_ENCRYPT', 'yes'),
            // 'trust_server_certificate' => env('DB_TRUST_SERVER_CERTIFICATE', 'false'),
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Migration Repository Table
    |--------------------------------------------------------------------------
    |
    | This table keeps track of all the migrations that have already run for
    | your application. Using this information, we can determine which of
    | the migrations on disk haven't actually been run on the database.
    |
    */

    'migrations' => [
        'table' => 'migrations',
        'update_date_on_publish' => true,
        'connection' => env('DB_MIGRATIONS_CONNECTION', env('DB_CONNECTION', 'mysql')),
    ],

    /*
    |--------------------------------------------------------------------------
    | Redis Databases
    |--------------------------------------------------------------------------
    |
    | Redis is an open source, fast, and advanced key-value store that also
    | provides a richer body of commands than a typical key-value system
    | such as Memcached. You may define your connection settings here.
    |
    */

    'redis' => [

        'client' => env('REDIS_CLIENT', 'phpredis'),

        'options' => [
            'cluster' => env('REDIS_CLUSTER', 'redis'),
            'prefix' => env('REDIS_PREFIX', Str::slug(env('APP_NAME', 'laravel'), '_').'_database_'),
        ],

        'default' => [
            'url' => env('REDIS_URL'),
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'username' => env('REDIS_USERNAME'),
            'password' => env('REDIS_PASSWORD'),
            'port' => env('REDIS_PORT', '6379'),
            'database' => env('REDIS_DB', '0'),
        ],

        'cache' => [
            'url' => env('REDIS_URL'),
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'username' => env('REDIS_USERNAME'),
            'password' => env('REDIS_PASSWORD'),
            'port' => env('REDIS_PORT', '6379'),
            'database' => env('REDIS_CACHE_DB', '1'),
        ],

    ],

];
