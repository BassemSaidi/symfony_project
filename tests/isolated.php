<?php
declare(strict_types=1);

// CLI only. Reuse local connection settings with a dedicated, fixed test schema.
if (PHP_SAPI !== 'cli') exit;
chdir(dirname(__DIR__));
require 'vendor/autoload.php';
(new Symfony\Component\Dotenv\Dotenv())->bootEnv('.env');
$url=$_SERVER['DATABASE_URL'];
$parts=parse_url($url);
if (!in_array($parts['host']??'', ['localhost','127.0.0.1','::1'],true)) throw new RuntimeException('Local MySQL required.');
$name='intervenio_adminmodules_test_client';
if (trim($parts['path'],'/')===$name) throw new RuntimeException('A separate database is required.');
$start=strpos($url,'/',strpos($url,'://')+3);
$testUrl=substr($url,0,$start).'/'.$name.(isset($parts['query'])?'?'.$parts['query']:'');
$env=['DATABASE_URL'=>$testUrl,'APP_ENV'=>'test','APP_DEBUG'=>'0']+getenv();
function runIsolated(array $command): void {
    global $env;
    $process=proc_open([PHP_BINARY,...$command],[STDIN,STDOUT,STDERR],$pipes,null,$env);
    if (!is_resource($process) || proc_close($process)!==0) exit(1);
}
$server=new PDO('mysql:host='.$parts['host'].';port='.($parts['port']??3306),rawurldecode($parts['user']),rawurldecode($parts['pass']??''));
$server->exec("CREATE DATABASE IF NOT EXISTS $name CHARACTER SET utf8mb4");
runIsolated(['bin/console','doctrine:migrations:migrate','--no-interaction']);
runIsolated(['bin/console','doctrine:schema:validate']);
foreach (['client','dashboard','users','admin-modules'] as $suite) {
    if (($argv[1]??'all')==='all' || $argv[1]===$suite) runIsolated(["tests/$suite.php"]);
}
