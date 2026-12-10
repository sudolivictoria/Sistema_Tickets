<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Candado de seguridad: los tests con RefreshDatabase BORRAN la base de datos.
     * Antes de que corra cualquier test (y antes de las migraciones), se verifica que la conexión apunte a una base de pruebas (nombre terminado en "_test") o a SQLite
     */
    public function createApplication()
    {
        $app = parent::createApplication();

        $conexion = $app['config']->get('database.default');
        $base = (string) $app['config']->get("database.connections.{$conexion}.database");

        $esBaseDePrueba = str_ends_with($base, '_test') || $base === ':memory:';

        if (! $esBaseDePrueba) {
            throw new RuntimeException(
                "TESTS DETENIDOS: la base configurada es \"{$base}\" y no es de pruebas. " .
                'Los tests vaciarían esa base. Ejecuta "php artisan config:clear" y verifica .env.testing.'
            );
        }

        return $app;
    }
}
