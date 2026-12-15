<?php

namespace Tests;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Tests that refresh the database roll back changes on every connection
     * Fort Vale writes to: the default one (people, actions) and the tickets
     * one (Oracle by default).
     *
     * @var array<int, string|null>
     */
    protected array $connectionsToTransact = [null];

    protected function setUp(): void
    {
        // Read from the environment because the configuration isn't loaded yet
        // when RefreshDatabase starts its transactions inside parent::setUp().
        $default = getenv('DB_CONNECTION') ?: null;
        $tickets = getenv('TICKETS_DB_CONNECTION') ?: 'oracle';

        $this->connectionsToTransact = $tickets === $default ? [$default] : [$default, $tickets];

        parent::setUp();
    }

    /**
     * Acts as another request that changes the record just after the next
     * request has loaded it: the first time a $model is read, $meanwhile
     * runs, so the code under test works on a copy that is out of date.
     *
     * @param  class-string<Model>  $model
     */
    protected function meanwhileOnceLoaded(string $model, Closure $meanwhile): void
    {
        $done = false;
        $model::retrieved(function (Model $loaded) use (&$done, $meanwhile): void {
            if (! $done) {
                $done = true;
                $meanwhile($loaded);
            }
        });
    }
}
