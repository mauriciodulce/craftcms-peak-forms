<?php

namespace MauricioDulce\PeakForms\Tests;

use CraftCms\Cms\License\LicenseInfoRefresh;
use CraftCms\Cms\Plugin\Testing\PluginTestCase;

abstract class TestCase extends PluginTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Installing a plugin makes the next request call the Craft API.
        $this->app->make(LicenseInfoRefresh::class)->cancel();
    }
}
