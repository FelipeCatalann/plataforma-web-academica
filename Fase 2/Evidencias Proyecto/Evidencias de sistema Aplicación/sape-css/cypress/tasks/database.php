<?php

declare(strict_types=1);

$worker = getenv('E2E_WORKER') ?: '';
$run = getenv('E2E_CYPRESS_RUN') ?: '';
$database = getenv('DB_DATABASE') ?: '';
$host = getenv('DB_HOST') ?: '';
$port = getenv('DB_PORT') ?: '';
$action = $argv[1] ?? '';

if (
    getenv('APP_ENV') !== 'testing'
    || getenv('E2E_ENABLED') !== 'true'
    || getenv('DB_CONNECTION') !== 'pgsql'
    || ! in_array(getenv('DB_URL'), [false, '', '(null)'], true)
    || ! in_array($host, ['127.0.0.1', 'localhost'], true)
    || preg_match('/\A[1-9][0-9]{0,4}\z/', $port) !== 1
    || preg_match('/\A[1-9][0-9]{0,18}\z/', $worker) !== 1
    || preg_match('/\A[0-9a-f]{32}\z/', $run) !== 1
    || $database !== 'sape_e2e_worker_'.$worker
    || ! in_array($action, ['create', 'mark'], true)
) {
    fwrite(STDERR, "La base Cypress debe ser local, desechable y marcada.\n");
    exit(1);
}

$target = $action === 'create' ? 'postgres' : $database;
try {
    $pdo = new PDO(
        "pgsql:host={$host};port={$port};dbname={$target}",
        (string) getenv('DB_USERNAME'),
        (string) getenv('DB_PASSWORD'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
    );
    if ($action === 'create') {
        $pdo->exec('CREATE DATABASE '.$database.' WITH TEMPLATE template0 ENCODING \'UTF8\'');
        $pdo->exec('ALTER DATABASE '.$database.' SET synchronous_commit TO off');
    } else {
        $pdo->beginTransaction();
        $pdo->exec('CREATE TABLE cypress_fixture_scope (run_id varchar(32) PRIMARY KEY)');
        $pdo->prepare('INSERT INTO cypress_fixture_scope (run_id) VALUES (?)')->execute([$run]);
        $pdo->commit();
    }
} catch (PDOException) {
    fwrite(STDERR, "Falló la preparación de PostgreSQL para Cypress. Comprueba el servicio local y los permisos de la cuenta de ensayo.\n");
    exit(1);
}
