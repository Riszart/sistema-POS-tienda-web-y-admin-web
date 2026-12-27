<?php

$sslCaPath = env('MYSQL_ATTR_SSL_CA');
$sslCaContent = env('DB_SSL_CA_CONTENT');

// Permite inyectar el certificado ca.pem de Aiven.io como variable de entorno en Render
if (!$sslCaPath && !empty($sslCaContent)) {
    $tmpCa = sys_get_temp_dir() . '/aiven-ca.pem';
    $normalized = str_replace('\\n', "\n", $sslCaContent);
    if (!file_exists($tmpCa) || md5_file($tmpCa) !== md5($normalized)) {
        @file_put_contents($tmpCa, $normalized);
    }
    if (file_exists($tmpCa)) {
        $sslCaPath = $tmpCa;
    }
}

$mysqlOptions = [];
if (extension_loaded('pdo_mysql')) {
    if ($sslCaPath) {
        $mysqlOptions[PDO::MYSQL_ATTR_SSL_CA] = $sslCaPath;
        $mysqlOptions[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = filter_var(
            env('DB_SSL_VERIFY_CERT', true),
            FILTER_VALIDATE_BOOLEAN
        );
    } elseif (strtoupper((string) env('DB_SSL_MODE', '')) === 'REQUIRED') {
        $mysqlOptions[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
    }
}

return [
    'default' => env('DB_CONNECTION', 'mysql'),
    'connections' => [
        'mysql' => [
            'driver' => 'mysql',
            'url' => env('DATABASE_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '3306'),
            'database' => env('DB_DATABASE', 'z3dgina_smartpos'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => 'InnoDB',
            'options' => $mysqlOptions,
        ],
    ],
    'migrations' => [
        'table' => 'migrations',
        'update_date_on_publish' => true,
    ],
];
