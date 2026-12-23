<?php
if (PHP_SAPI !== 'cli') exit;
if (!is_file(dirname(__DIR__)."/.env")) copy(dirname(__DIR__)."/.env.example", dirname(__DIR__)."/.env");
$file = dirname(__DIR__).'/.env.local';
if (!file_exists($file) || !preg_match('/^APP_SECRET=.+/m', file_get_contents($file))) {
    if (false === file_put_contents($file, "\nAPP_SECRET=".bin2hex(random_bytes(32))."\n", FILE_APPEND | LOCK_EX)) exit(1);
}
echo "Configuration locale prête.\n";
