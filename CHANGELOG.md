# Changelog

## 1.1.0 - 2026-12-12

- `open` on a button opens the app at an app path, such as `'open' => '/today'`, after running the control's action. With `open`, the action is optional. On iOS the control opens the app with an App Intent, and on Android the tile opens it and collapses Quick Settings. A locked Android phone asks for its PIN first; this is not yet verified on a passcode-protected iPhone.

## 1.0.0 - 2026-12-12

- First stable release, with the same code as 1.0.0-beta2. It now runs on a physical iPhone and Android phone in signed TestFlight and Google Play builds.

## 1.0.0-beta2 - 2026-12-12

- `ControlPush::message()` builds a Firebase Cloud Messaging data message that sets a control's state from a server. An FCM push plugin such as nativephp/mobile-firebase dispatches it in the app's PHP, in the background when the app is closed.
- iOS: control state and queued presses now use keys prefixed `firstlight.quick-controls.` in the App Group, so other Firstlight plugins sharing the group, such as Widgets, can't take Quick Controls' queued presses or have theirs taken. An update from beta1 keeps each control's state and runs the presses queued before it, taking only entries that are control presses from the old shared queue.

## 1.0.0-beta1 - 2026-12-12

- Control Center controls on iOS and Quick Settings tiles on Android, defined in `config/quick-controls.php`: toggles and buttons with a title, icon and status line, up to five.
- iOS: a WidgetKit extension target added to NativePHP's Xcode project at build time, sharing control state with the app through an App Group.
- Android: a Quick Settings tile service declared per control at build time.
- Presses run an invokable PHP class, starting the app's PHP in the background when the app is closed, and queue for the next launch when PHP can't start. `unlock` asks for the passcode first on a locked phone.
- `QuickControls::set()` and `state()` change and read what a control shows.
