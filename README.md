# Firstlight Quick Controls

Quick Controls lets people control your NativePHP Mobile app from outside it: Control Center controls on iOS and Quick Settings tiles on Android, defined once in `config/quick-controls.php`.

- **Toggles and buttons:** a toggle is on or off, and a button runs an action. Each can show a short status line, such as "Taking patients".
- **Presses run PHP with the app closed:** each control names an invokable PHP class. When someone presses it, the system starts the app's PHP in the background, runs the action, and shows the state it returns. If PHP can't start, the press is queued and runs on the next launch.
- **Unlock first:** with `unlock`, iOS and Android ask for the passcode before a press on a locked phone runs.

Free and MIT licensed. Composer package `firstlightui/quick-controls`, PHP namespace `FirstlightUI\QuickControls`, Kotlin package `dev.firstlightui.plugins.quick_controls`. Requires PHP 8.4 or later, `nativephp/mobile` ^4.9, Android 8 (API 26) or later and iOS 18 or later.

It runs on the iOS 27 simulator, the Android 17 emulator, and a physical iPhone and Android phone in signed TestFlight and Google Play builds of Firstlight Showcase 1.3.1.

## What this does not do

- **Add controls at runtime.** iOS and Android both need each control compiled into the app, so controls come from config and change on the next build. Up to five.
- **Lock Screen or Action button placement on its own.** iOS lets people put the same controls on the Lock Screen and Action button; the plugin doesn't add anything for that, and it hasn't been checked.

## Install

```bash
composer require firstlightui/quick-controls
php artisan native:plugin:register firstlightui/quick-controls
php artisan vendor:publish --tag=quick-controls-config
```

There is nothing to add to Xcode or `AndroidManifest.xml` yourself. On every `native:run` and `native:build`, the plugin's build hook adds a WidgetKit extension with one control per entry on iOS, and a Quick Settings tile service per entry on Android.

### iOS signing

The extension is an app of its own inside yours, with the bundle ID `<app id>.quickcontrols`, and both share the App Group `group.<app id>`, where control state lives. Simulators and development builds sign automatically. Release builds need the App Group registered and assigned to both identifiers, and a provisioning profile for the extension: [Share Receiver's README](https://github.com/firstlightui/share-receiver#release-builds) walks through the same steps. Name the extension's profile in the build environment:

```dotenv
QUICK_CONTROLS_IOS_PROVISIONING_PROFILE="<extension profile name>"
```

NativePHP Mobile 4.9 can't yet export an App Store build that keeps an extension's entitlements; support is in review in [NativePHP/mobile-air#696](https://github.com/NativePHP/mobile-air/pull/696) and [#794](https://github.com/NativePHP/mobile-air/pull/794). Until then, bind a `native:package` command that exports through Xcode with each extension's profile, as [Firstlight Showcase does](https://github.com/firstlightui/showcase/blob/main/app/Console/Commands/PackageWithExtensions.php). On Bifrost, install the extension profiles into `~/Library/Developer/Xcode/UserData/Provisioning Profiles` with a custom build command, as [Share Receiver's README](https://github.com/firstlightui/share-receiver#bifrost) shows.

## Define controls

```php
// config/quick-controls.php
'controls' => [
    'clinic.open' => [
        'type' => 'toggle',
        'title' => 'Clinic open',
        'action' => App\Actions\ToggleClinic::class,
        'icon' => 'door.left.hand.open',   // SF Symbol on iOS
        'android_icon' => 'power',          // power, schedule, play or check
        'unlock' => true,
    ],
    'visits.start' => [
        'type' => 'button',
        'title' => 'Start visit',
        'action' => App\Actions\StartVisit::class,
        'icon' => 'stethoscope',
        'android_icon' => 'play',
    ],
],
```

## Open the app

A button with `open` opens the app at an app path. When it also has an `action`, the action runs first, so the screen it opens can show the result. Toggles can't open the app.

```php
'schedule.today' => [
    'title' => 'Today',
    'open' => '/today',            // a path starting with a single /
    'icon' => 'calendar',
    'android_icon' => 'schedule',
],
```

On iOS the control opens the app and NativePHP routes to the path, as a deep link would, so route middleware runs. On Android the tile opens the app at the path and closes Quick Settings. On a locked Android phone the PIN prompt comes first. Whether a passcode-protected iPhone asks first is not yet verified.

## Handle a press

The action receives a `ControlPress` and returns the `ControlState` the control shows next. For a toggle, `$press->on` is the value the person switched it to; for a button it is null.

```php
use FirstlightUI\QuickControls\ControlPress;
use FirstlightUI\QuickControls\ControlState;

final class ToggleClinic
{
    public function __invoke(ControlPress $press): ControlState
    {
        // Tell your server here.
        return new ControlState($press->on, $press->on ? 'Taking patients' : 'Closed');
    }
}
```

The action runs in the app's PHP, in the background when the app is closed, so keep it short. Format times in the person's timezone: the app's `app.timezone` is usually UTC. `$press->queued` is true when PHP couldn't start at the time of the press and the action runs on the next launch instead; `$press->pressedAt` is when it was pressed. An action that returns nothing leaves a toggle at the value the person chose.

## Change a control from the app

When something in the app changes what a control shows, set its state:

```php
use FirstlightUI\QuickControls\ControlState;
use FirstlightUI\QuickControls\Facades\QuickControls;

QuickControls::set('clinic.open', ControlState::on('Taking patients'));

QuickControls::state('clinic.open');   // what the control shows now
```

## Update a control from your server

A server sends a control's new state through Firebase Cloud Messaging. The phone needs an FCM push plugin that dispatches data messages in the app's PHP, such as [nativephp/mobile-firebase](https://nativephp.com/plugins/nativephp/mobile-firebase). It starts the app's PHP in the background, even when the app is closed, and this plugin shows the state.

```php
use FirstlightUI\QuickControls\ControlPush;
use FirstlightUI\QuickControls\ControlState;

$message = ControlPush::message('clinic.open', ControlState::off('Closed by reception'));

// Send ['message' => $message + ['token' => $fcmToken]] to the FCM v1 API.
```

`message()` builds a data-only message, so nothing appears in the notification shade. iOS delivers background pushes when it judges best and not at all after the person force-quits the app, so a pushed update can arrive late. Android delivers them at once.

## Development

```bash
composer test && composer lint && composer analyse
resources/android/gradlew -p resources/android compileHostCheckKotlin   # needs ANDROID_HOME with platform 36
```
