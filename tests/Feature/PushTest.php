<?php

use FirstlightUI\QuickControls\ControlPush;
use FirstlightUI\QuickControls\ControlState;

// Stands in for NativePHP's bridge, recording what PHP asked the device to do.
if (! function_exists('nativephp_call')) {
    function nativephp_call(string $method, string $parameters): string
    {
        $GLOBALS['nativephp_calls'][] = [$method, json_decode($parameters, true)];

        return json_encode(['status' => 'success', 'data' => ['set' => true]]);
    }
}

beforeEach(function () {
    $GLOBALS['nativephp_calls'] = [];
    config(['quick-controls.controls' => ['clinic.open' => ['type' => 'toggle', 'title' => 'Clinic open', 'action' => 'App\\Toggle']]]);
});

/** What an FCM push plugin such as nativephp/mobile-firebase does with a data message. */
function deliver(array $message): void
{
    $event = $message['data']['event'];

    event(new $event(...json_decode($message['data']['payload'], true)));
}

it('sets the pushed state on the device when the message arrives', function () {
    deliver(ControlPush::message('clinic.open', ControlState::off('Closed by reception')));

    expect($GLOBALS['nativephp_calls'])->toBe([['QuickControls.Set', ['id' => 'clinic.open', 'state' => ['on' => false, 'status' => 'Closed by reception']]]]);
});

it('ignores a state pushed for a control the app does not have', function () {
    deliver(ControlPush::message('visits.start', ControlState::on()));

    expect($GLOBALS['nativephp_calls'])->toBe([]);
});
