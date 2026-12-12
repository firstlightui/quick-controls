<?php

declare(strict_types=1);

namespace FirstlightUI\QuickControls\Events;

/**
 * A control's new state, sent from a server in a data message that ControlPush::message() built.
 * An FCM push plugin such as nativephp/mobile-firebase dispatches it in the app's PHP, which it
 * starts in the background when the app is closed, and the plugin shows the state.
 */
final readonly class ControlPushed
{
    public function __construct(
        public string $control,
        public bool $on,
        public ?string $status = null,
    ) {}
}
