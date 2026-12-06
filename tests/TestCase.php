<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Protección: las pruebas usan RefreshDatabase, que borra las tablas.
     * Si por un error de configuración apuntaran a la base de la demo, se detienen
     * ANTES de tocar nada.
     */
    public function createApplication()
    {
        $app = parent::createApplication();

        $connection = $app['config']->get('database.default');
        $database = (string) $app['config']->get("database.connections.{$connection}.database");

        if (! str_ends_with($database, '_test') && $database !== ':memory:') {
            throw new RuntimeException(
                "Las pruebas se negaron a ejecutarse sobre la base '{$database}'. Deben usar una base que termine en '_test'."
            );
        }

        return $app;
    }
}
