<?php

namespace Tests;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * actingAs() swaps users without a real login, so the session would keep the previous
     * user's password fingerprint and the session check would sign the new user out.
     * Drop it here, the same way a real Auth::login() refreshes it.
     */
    public function be(Authenticatable $user, $guard = null)
    {
        if ($this->app->bound('session.store')) {
            $this->app['session.store']->forget('password_hash_'.($guard ?? config('auth.defaults.guard')));
        }

        return parent::be($user, $guard);
    }

    protected function setUp(): void
    {
        parent::setUp();
        // A limit one test set for its own work must not stop a later, slower one.
        set_time_limit(0);
    }
}
