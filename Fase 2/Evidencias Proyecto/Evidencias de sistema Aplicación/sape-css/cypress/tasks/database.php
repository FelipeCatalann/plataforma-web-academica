<?php

declare(strict_types=1);

use Tests\Support\E2E\Guardas;

require __DIR__.'/../../vendor/autoload.php';

try {
    $entorno = Guardas::entorno();
    $accion = $argv[1] ?? '';
    if (! in_array($accion, ['create', 'mark'], true)) {
        throw new LogicException('Acción de preparación de base de ensayo no disponible.');
    }

    ['base' => $base, 'host' => $host, 'puerto' => $puerto, 'marca' => $marca] = $entorno;
    $destino = $accion === 'create' ? 'postgres' : $base;
    $pdo = new PDO(
        "pgsql:host={$host};port={$puerto};dbname={$destino}",
        (string) getenv('DB_USERNAME'),
        (string) getenv('DB_PASSWORD'),
    );

    if ($accion === 'create') {
        $pdo->exec('CREATE DATABASE '.$base." WITH TEMPLATE template0 ENCODING 'UTF8'");
    } else {
        $pdo->beginTransaction();
        $pdo->exec('CREATE TABLE public.cypress_fixture_scope (run_id varchar(32) PRIMARY KEY)');
        $pdo->prepare('INSERT INTO public.cypress_fixture_scope (run_id) VALUES (?)')->execute([$marca]);
        $pdo->commit();
    }
} catch (PDOException) {
    fwrite(STDERR, "No se pudo preparar PostgreSQL para Cypress.\n");
    exit(1);
} catch (LogicException $error) {
    fwrite(STDERR, $error->getMessage().PHP_EOL);
    exit(1);
}
