<?php

return [
    'db' => [
        'host' => 'localhost',
        'username' => 'your_database_user',
        'password' => 'replace-me',
        'database' => 'libraryhub_db',
    ],
    'mail' => [
        'smtp_host' => 'smtp.gmail.com',
        'smtp_username' => 'your-address@gmail.com',
        'smtp_password' => 'your-gmail-app-password',
        'smtp_port' => 587,
    ],
    'encryption_key' => 'replace-with-at-least-32-random-bytes',
    'base_url' => 'http://localhost/LibraryHub',
    'log_file' => 'C:/xampp/LibraryHub-private/libraryhub-error.log',
    'session' => [
        'idle_timeout_seconds' => 1800,
        'absolute_timeout_seconds' => 10,
        'absolute_warning_seconds' => 5,
    ],
];
