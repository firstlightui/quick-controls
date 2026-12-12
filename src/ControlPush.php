<?php

declare(strict_types=1);

namespace FirstlightUI\QuickControls;

use FirstlightUI\QuickControls\Events\ControlPushed;
use InvalidArgumentException;

/**
 * Server side: the Firebase Cloud Messaging message that sets a control's state on a phone.
 *
 * It is a data message for an FCM push plugin such as nativephp/mobile-firebase, which starts the
 * app's PHP in the background and dispatches ControlPushed. Add the device's FCM token and send it
 * with the FCM v1 API from your server. iOS delivers background pushes when it chooses, so a
 * control may update minutes later, and not at all after the person force-quits the app.
 */
final class ControlPush
{
    /**
     * The FCM v1 `message` object, without its `token`.
     *
     * @return array<string, mixed>
     */
    public static function message(string $control, ControlState $state): array
    {
        if (preg_match('/^[a-z0-9]+(?:[.-][a-z0-9]+)*$/', $control) !== 1) {
            throw new InvalidArgumentException("[{$control}] is not a valid control id.");
        }

        return [
            'data' => [
                'event' => ControlPushed::class,
                'payload' => json_encode(['control' => $control] + $state->toArray(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            ],
            'android' => ['priority' => 'high'],
            'apns' => [
                'headers' => ['apns-push-type' => 'background', 'apns-priority' => '5'],
                'payload' => ['aps' => ['content-available' => 1]],
            ],
        ];
    }
}
