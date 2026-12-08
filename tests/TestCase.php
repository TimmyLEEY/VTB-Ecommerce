<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();

        /*
        |--------------------------------------------------------------------------
        | Verify Testing Configuration
        |--------------------------------------------------------------------------
        */

        $connection = $app['config']->get(
            'database.default'
        );

        $database = $app['config']->get(
            "database.connections.{$connection}.database"
        );

        $databaseUrl = $app['config']->get(
            "database.connections.{$connection}.url"
        );

        if (
            !$app->environment('testing')
            || $connection !== 'mysql'
            || $database !== 'vtb_testing'
            || !empty($databaseUrl)
        ) {
            throw new RuntimeException(
                'Unsafe testing configuration. Tests must use the isolated vtb_testing database.'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Verify Actual Database Connection
        |--------------------------------------------------------------------------
        */

        $databaseConnection = $app['db']->connection(
            $connection
        );

        $actualDatabase = $databaseConnection->selectOne(
            'SELECT DATABASE() AS database_name',
            [],
            false
        );

        if (
            $databaseConnection->getDriverName() !== 'mysql'
            || ($actualDatabase->database_name ?? null) !== 'vtb_testing'
        ) {
            throw new RuntimeException(
                'Unsafe database connection. Automated tests have been stopped to protect the main VTB database.'
            );
        }

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }
}