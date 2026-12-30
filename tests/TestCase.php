<?php

namespace Tests;

use App\Models\Enterprise;
use App\Services\Subscriptions\SubscriptionService;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Tests must not depend on a built frontend (public/build/manifest.json).
        $this->withoutVite();

        // Bookkeeping fixtures create enterprises directly. Production grants lifetime
        // only to enterprises already added; tests opt into pending when checking plans.
        if ($this->app !== null) {
            Enterprise::created(function (Enterprise $enterprise): void {
                app(SubscriptionService::class)->grantLifetime($enterprise);
            });
        }
    }
}
