<?php

return [
    /*
    | The controls people can add to Control Center on iOS and Quick Settings on Android. They are
    | compiled into the app, so a change takes effect on the next build. Up to five.
    |
    | Each id maps to:
    |   type          'toggle' (on or off) or 'button'
    |   title         the name people see when they add the control
    |   action        an invokable class that receives a ControlPress and may return a ControlState
    |   icon          an SF Symbol on iOS, such as 'door.left.hand.open'
    |   android_icon  one of 'power', 'schedule', 'play' or 'check'
    |   unlock        ask the person to unlock the phone before the action runs
    |   open          buttons only: an app path such as '/today' to open the app at, after the
    |                 action runs; with open, the action is optional
    |
    | Example:
    |   'clinic.open' => [
    |       'type' => 'toggle',
    |       'title' => 'Clinic open',
    |       'action' => App\Actions\ToggleClinic::class,
    |       'icon' => 'door.left.hand.open',
    |       'android_icon' => 'power',
    |       'unlock' => true,
    |   ],
    */
    'controls' => [],

    'ios' => [
        // The control extension's bundle id is <app id>.<suffix>.
        'extension_suffix' => 'quickcontrols',

        // The App Group the app and the extension share; null for group.<app id>.
        'app_group' => env('QUICK_CONTROLS_IOS_APP_GROUP'),

        // Name of the extension's App Store provisioning profile, for manual release signing.
        'provisioning_profile' => env('QUICK_CONTROLS_IOS_PROVISIONING_PROFILE'),
    ],
];
