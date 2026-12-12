<?php

declare(strict_types=1);

namespace FirstlightUI\QuickControls\Facades;

use FirstlightUI\QuickControls\Control;
use FirstlightUI\QuickControls\ControlPress;
use FirstlightUI\QuickControls\ControlState;
use Illuminate\Support\Facades\Facade;

/**
 * @method static list<Control> controls()
 * @method static Control control(string $id)
 * @method static bool set(string $id, ControlState $state)
 * @method static ControlState|null state(string $id)
 * @method static ControlState run(ControlPress $press)
 * @method static int runQueuedPresses()
 *
 * @see \FirstlightUI\QuickControls\QuickControls
 */
final class QuickControls extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \FirstlightUI\QuickControls\QuickControls::class;
    }
}
