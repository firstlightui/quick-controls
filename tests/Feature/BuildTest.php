<?php

use FirstlightUI\QuickControls\Build\AndroidTiles;
use FirstlightUI\QuickControls\Build\IosControlsExtension;
use FirstlightUI\QuickControls\Control;

function quickControls(): array
{
    return Control::all([
        'clinic.open' => ['type' => 'toggle', 'title' => 'Clinic "open"', 'action' => 'App\\Toggle', 'icon' => 'door.left.hand.open', 'unlock' => true],
        'visits.start' => ['title' => 'Start visit', 'action' => 'App\\Start', 'android_icon' => 'play'],
    ]);
}

it('adds the control extension to NativePHP\'s Xcode project and takes it out again', function () {
    $original = (string) file_get_contents(dirname(__DIR__, 2).'/vendor/nativephp/mobile/resources/xcode/NativePHP.xcodeproj/project.pbxproj');

    $once = IosControlsExtension::pbxproj($original, 'com.example.app.quickcontrols', null);

    expect(IosControlsExtension::pbxproj($once, 'com.example.app.quickcontrols', null))->toBe($once)
        ->and(IosControlsExtension::strip($once))->toBe($original)
        ->and($once)->toContain('PRODUCT_BUNDLE_IDENTIFIER = com.example.app.quickcontrols;')
        ->and($once)->toContain('CODE_SIGN_ENTITLEMENTS = FirstlightQuickControls.entitlements;')
        ->and(substr_count($once, '{'))->toBe(substr_count($once, '}'));
});

it('writes one control widget per control, with the intent its type and unlock need', function () {
    $swift = IosControlsExtension::swift(quickControls());

    expect(substr_count($swift, ': ControlWidget {'))->toBe(2)
        ->and($swift)->toContain('FirstlightQuickUnlockedToggleIntent(control: "clinic.open")')
        ->and($swift)->toContain('FirstlightQuickButtonIntent(control: "visits.start")')
        ->and($swift)->toContain('ControlWidgetToggle("Clinic \"open\""')
        ->and($swift)->toContain('systemImage: "door.left.hand.open"')
        ->and($swift)->toContain('Label("Start visit", systemImage: "bolt.fill")')
        ->and($swift)->toContain('.firstlightControlStatus(value.status)');
});

it('declares a tile service per control, replacing its earlier block', function () {
    $original = (string) file_get_contents(dirname(__DIR__, 2).'/vendor/nativephp/mobile/resources/androidstudio/app/src/main/AndroidManifest.xml');

    $once = AndroidTiles::manifest($original, quickControls());

    expect(AndroidTiles::manifest($once, quickControls()))->toBe($once)
        ->and(AndroidTiles::manifest($once, []))->toBe($original)
        ->and($once)->toContain('android:name="'.AndroidTiles::SLOT_CLASS.'0"')
        ->and($once)->toContain('android:name="'.AndroidTiles::SLOT_CLASS.'1"')
        ->and($once)->toContain('android:label="Clinic &quot;open&quot;"')
        ->and($once)->toContain('android:icon="@drawable/quick_controls_play"')
        ->and(substr_count($once, 'BIND_QUICK_SETTINGS_TILE'))->toBe(2)
        ->and(simplexml_load_string($once))->not->toBeFalse();

});

it('adds the App Group to the app\'s entitlements once, keeping other groups', function () {
    $theirs = "<?xml version=\"1.0\"?>\n<plist version=\"1.0\">\n<dict>\n\t<key>com.apple.security.application-groups</key>\n\t<array>\n\t\t<string>group.other</string>\n\t</array>\n</dict>\n</plist>\n";
    $merged = IosControlsExtension::appEntitlements($theirs, 'group.com.example.app');

    expect(IosControlsExtension::appEntitlements($merged, 'group.com.example.app'))->toBe($merged)
        ->and($merged)->toContain('<string>group.other</string>')
        ->and($merged)->toContain('<string>group.com.example.app</string>');
});

it('refuses controls the platforms can\'t show', function (array $controls) {
    expect(fn () => Control::all($controls))->toThrow(InvalidArgumentException::class);
})->with([
    'a sixth control' => [array_fill_keys(['a', 'b', 'c', 'd', 'e', 'f'], ['title' => 'x', 'action' => 'X'])],
    'an unknown type' => [['a' => ['type' => 'slider', 'title' => 'x', 'action' => 'X']]],
    'no action' => [['a' => ['title' => 'x']]],
    'an Android icon the plugin lacks' => [['a' => ['title' => 'x', 'action' => 'X', 'android_icon' => 'rocket']]],
    'an id with capitals' => [['Clinic' => ['title' => 'x', 'action' => 'X']]],
]);
