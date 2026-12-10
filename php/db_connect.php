<?php

$configPath = 'C:/xampp/LibraryHub-private/app_config.php';
if (!is_file($configPath)) {
    http_response_code(503);
    exit('LibraryHub configuration is missing.');
}

$appConfig = require $configPath;
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $conn = new mysqli(
        $appConfig['db']['host'],
        $appConfig['db']['username'],
        $appConfig['db']['password'],
        $appConfig['db']['database']
    );
    $conn->set_charset('utf8mb4');
    $conn->query("SET time_zone = '+08:00'");
} catch (Throwable $e) {
    error_log(
        '[' . date('c') . '] Database connection failed: ' . $e->getMessage() . PHP_EOL,
        3,
        $appConfig['log_file'] ?? 'C:/xampp/LibraryHub-private/libraryhub-error.log'
    );
    http_response_code(503);
    exit('LibraryHub is temporarily unavailable.');
}
