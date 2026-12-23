<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Tests;

use Illuminate\Foundation\Application;

/** Boots the module with the JSON API enabled (set before providers boot). */
abstract class ApiTestCase extends TestCase
{
    /**
     * @param  Application  $app
     */
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('inbox.http.mode', 'api');
    }
}
