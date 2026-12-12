<?php

use FirstlightUI\QuickControls\Console\RunControlCommand;
use FirstlightUI\QuickControls\ControlPress;
use FirstlightUI\QuickControls\ControlState;
use Illuminate\Support\Facades\Artisan;

final class ToggleClinic
{
    public function __invoke(ControlPress $press): ControlState
    {
        return new ControlState((bool) $press->on, $press->on ? 'Taking patients' : 'Closed');
    }
}

final class StartVisit
{
    public function __invoke(ControlPress $press): void {}
}

beforeEach(fn () => config(['quick-controls.controls' => [
    'clinic.open' => ['type' => 'toggle', 'title' => 'Clinic open', 'action' => ToggleClinic::class],
    'visits.start' => ['title' => 'Start visit', 'action' => StartVisit::class],
]]));

function press(array $options): array
{
    $exit = Artisan::call('quick-controls:run', $options + ['--id' => 'a1b2c3d4', '--at' => '1765500000000']);
    $line = trim(Artisan::output());

    return [$exit, json_decode(substr($line, strlen(RunControlCommand::RESULT_PREFIX)), true)];
}

it('passes a toggle the value it was switched to and returns the state the action chose', function () {
    [$exit, $result] = press(['--control' => 'clinic.open', '--on' => '1']);
    expect($exit)->toBe(0)->and($result['state'])->toBe(['on' => true, 'status' => 'Taking patients']);

    [, $result] = press(['--control' => 'clinic.open', '--on' => '0']);
    expect($result['state'])->toBe(['on' => false, 'status' => 'Closed']);
});

it('runs a button whose action returns nothing', function () {
    [$exit, $result] = press(['--control' => 'visits.start', '--on' => '']);

    expect($exit)->toBe(0)->and($result['ran'])->toBeTrue()->and($result['state']['on'])->toBeFalse();
});

it('reports a control that is not configured without running anything', function () {
    [$exit, $result] = press(['--control' => 'clinic.closed', '--on' => '1']);

    expect($exit)->toBe(1)->and($result['ran'])->toBeFalse();
});
