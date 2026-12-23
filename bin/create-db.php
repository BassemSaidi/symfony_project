<?php
use Symfony\Component\Dotenv\Dotenv;

if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__).'/vendor/autoload.php';
(new Dotenv())->bootEnv(dirname(__DIR__).'/.env');
$url = parse_url($_SERVER['DATABASE_URL'] ?? '');
if (($url['scheme'] ?? '') !== 'mysql' || ($url['path'] ?? '') !== '/intervenio_invites'
    || !in_array($url['host'] ?? '', ['127.0.0.1','localhost'], true)
    || ($_SERVER['APP_ENV'] ?? '') !== 'dev') {
    fwrite(STDERR, "Configuration attendue : environnement dev et base MySQL locale intervenio_invites.\n"); exit(1);
}
try {
    $db = new PDO('mysql:host='.$url['host'].';port='.($url['port'] ?? 3306).';charset=utf8mb4',
        rawurldecode($url['user'] ?? ''), rawurldecode($url['pass'] ?? ''),
        [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $db->exec('CREATE DATABASE IF NOT EXISTS intervenio_invites CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    echo "Base intervenio_invites prête.\n";
} catch (PDOException $e) {
    fwrite(STDERR, "Erreur MySQL ".($e->errorInfo[1] ?? $e->getCode()).". Vérifier MySQL, le port et les identifiants dans .env.local.\n");
    exit(1);
}
