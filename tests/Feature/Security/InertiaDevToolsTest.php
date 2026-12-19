<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use Inertia\DevTools\DevTools;
use Tests\TestCase;

/**
 * Inertia v3 devtools record every request (with page props) and, in the local
 * environment, serve them to any visitor. They must stay off unless explicitly enabled.
 */
class InertiaDevToolsTest extends TestCase
{
    public function test_devtools_are_off_even_in_the_local_environment(): void
    {
        $this->app->detectEnvironment(fn () => 'local');

        $this->assertTrue($this->app->environment('local'));
        $this->assertFalse(DevTools::enabled());
    }

    public function test_devtools_routes_are_not_registered(): void
    {
        $this->get('/_inertia/devtools/entries')->assertNotFound();
    }
}
