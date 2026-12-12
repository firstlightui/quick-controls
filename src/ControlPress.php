<?php

declare(strict_types=1);

namespace FirstlightUI\QuickControls;

use Carbon\CarbonImmutable;

/**
 * One press of a control, handed to the control's action class.
 *
 * For a toggle, $on is the value the person switched it to; for a button it is null. pressedAt is
 * earlier than now when the press was queued and runs on a later launch.
 */
final readonly class ControlPress
{
    public function __construct(
        public string $id,
        public string $control,
        public ?bool $on,
        public CarbonImmutable $pressedAt,
        public bool $queued,
    ) {}
}
