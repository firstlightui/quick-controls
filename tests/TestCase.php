<?php

declare(strict_types=1);

namespace FirstlightUI\QuickControls\Tests;

use FirstlightUI\QuickControls\QuickControlsServiceProvider;
use Native\Mobile\NativeServiceProvider;
use Orchestra\Testbench\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [
            NativeServiceProvider::class,
            QuickControlsServiceProvider::class,
        ];
    }
}
