import AppIntents
import Foundation
import WidgetKit

/// Compiled into both the app and the control extension: the stored state the system draws, the
/// presses PHP has not run yet, and the intents a press performs.
///
/// Both live in the App Group named by FirstlightQuickControlsAppGroup in each Info.plist, because
/// iOS may run a control's intent in the extension, which can't run PHP, or in the app.
enum FirstlightQuickControlStore {
    struct Value: Codable, Hashable {
        var on: Bool
        var status: String?
    }

    static func kind(_ id: String) -> String { "dev.firstlightui.quick-controls.\(id)" }

    private static var defaults: UserDefaults {
        let group = Bundle.main.object(forInfoDictionaryKey: "FirstlightQuickControlsAppGroup") as? String
        return group.flatMap { UserDefaults(suiteName: $0) } ?? .standard
    }

    private static let lock = NSLock()
    // Namespaced: other Firstlight plugins, such as Widgets, keep their own keys in the same App Group.
    private static let queueKey = "firstlight.quick-controls.queued-presses"
    private static let limit = 100

    // beta1 kept state under state.<id> and presses under queued-presses, unprefixed. Read them
    // once so an update keeps each toggle's value and runs presses queued before it.
    private static let legacyQueueKey = "queued-presses"
    private static func legacyStateKey(_ id: String) -> String { "state.\(id)" }

    static func value(_ id: String) -> Value {
        let key = "firstlight.quick-controls.state.\(id)"
        if defaults.data(forKey: key) == nil, let legacy = defaults.data(forKey: legacyStateKey(id)) {
            defaults.set(legacy, forKey: key)
            defaults.removeObject(forKey: legacyStateKey(id))
        }
        guard let data = defaults.data(forKey: key),
              let value = try? JSONDecoder().decode(Value.self, from: data) else { return Value(on: false, status: nil) }
        return value
    }

    static func set(_ id: String, _ value: Value) {
        if let data = try? JSONEncoder().encode(value) { defaults.set(data, forKey: "firstlight.quick-controls.state.\(id)") }
        ControlCenter.shared.reloadControls(ofKind: kind(id))
    }

    static func enqueue(_ entry: [String: Any]) {
        lock.withLock {
            var entries = defaults.array(forKey: queueKey) as? [[String: Any]] ?? []
            entries.append(entry)
            defaults.set(Array(entries.suffix(limit)), forKey: queueKey)
        }
    }

    static func takeAll() -> [[String: Any]] {
        lock.withLock {
            // Another plugin may have written to the unprefixed queue too, so take only entries
            // shaped like a control press and leave the rest where they are.
            let legacy = defaults.array(forKey: legacyQueueKey) as? [[String: Any]] ?? []
            let isPress = { (entry: [String: Any]) in entry["control"] is String && entry["widget"] == nil && entry["key"] == nil }
            let others = legacy.filter { !isPress($0) }
            if others.isEmpty { defaults.removeObject(forKey: legacyQueueKey) } else if others.count != legacy.count { defaults.set(others, forKey: legacyQueueKey) }

            let entries = defaults.array(forKey: queueKey) as? [[String: Any]] ?? []
            defaults.removeObject(forKey: queueKey)
            return legacy.filter(isPress) + entries
        }
    }

    /// A press: in the app, run its PHP action now; in the extension, show the switched value at
    /// once and queue the press for the app.
    static func press(_ id: String, on: Bool?) async {
        #if FIRSTLIGHT_QUICK_CONTROLS_EXTENSION
        queue(id, on: on)
        #else
        await FirstlightQuickControlPresses.run(id, on: on)
        #endif
    }

    static func queue(_ id: String, on: Bool?) {
        var entry: [String: Any] = ["id": UUID().uuidString.lowercased(), "control": id,
                                    "at": Int(Date().timeIntervalSince1970 * 1000)]
        entry["on"] = on
        enqueue(entry)
        // The old status describes the old value, so show plain On or Off until PHP runs.
        if let on { set(id, Value(on: on, status: nil)) }
    }
}

struct FirstlightQuickControlProvider: ControlValueProvider {
    let id: String

    var previewValue: FirstlightQuickControlStore.Value { .init(on: false, status: nil) }

    func currentValue() async throws -> FirstlightQuickControlStore.Value {
        FirstlightQuickControlStore.value(id)
    }
}

// Four intent types, because authenticationPolicy is static. LiveActivityIntent asks iOS to run
// the intent in the app's process, launched in the background, where PHP can run.

struct FirstlightQuickToggleIntent: SetValueIntent, LiveActivityIntent {
    static let title: LocalizedStringResource = "Quick control"
    static let isDiscoverable = false
    static let authenticationPolicy: IntentAuthenticationPolicy = .alwaysAllowed

    @Parameter(title: "Control") var control: String
    @Parameter(title: "On") var value: Bool

    init() {}
    init(control: String) { self.control = control }

    func perform() async throws -> some IntentResult {
        await FirstlightQuickControlStore.press(control, on: value)
        return .result()
    }
}

struct FirstlightQuickUnlockedToggleIntent: SetValueIntent, LiveActivityIntent {
    static let title: LocalizedStringResource = "Quick control"
    static let isDiscoverable = false
    static let authenticationPolicy: IntentAuthenticationPolicy = .requiresAuthentication

    @Parameter(title: "Control") var control: String
    @Parameter(title: "On") var value: Bool

    init() {}
    init(control: String) { self.control = control }

    func perform() async throws -> some IntentResult {
        await FirstlightQuickControlStore.press(control, on: value)
        return .result()
    }
}

struct FirstlightQuickButtonIntent: LiveActivityIntent {
    static let title: LocalizedStringResource = "Quick control"
    static let isDiscoverable = false
    static let authenticationPolicy: IntentAuthenticationPolicy = .alwaysAllowed

    @Parameter(title: "Control") var control: String

    init() {}
    init(control: String) { self.control = control }

    func perform() async throws -> some IntentResult {
        await FirstlightQuickControlStore.press(control, on: nil)
        return .result()
    }
}

struct FirstlightQuickUnlockedButtonIntent: LiveActivityIntent {
    static let title: LocalizedStringResource = "Quick control"
    static let isDiscoverable = false
    static let authenticationPolicy: IntentAuthenticationPolicy = .requiresAuthentication

    @Parameter(title: "Control") var control: String

    init() {}
    init(control: String) { self.control = control }

    func perform() async throws -> some IntentResult {
        await FirstlightQuickControlStore.press(control, on: nil)
        return .result()
    }
}

/// A button that opens the app at a path, running the control's PHP action first when it has one.
/// iOS opens the app to run it, so it always runs in the app's process, never in the extension.
struct FirstlightQuickOpenIntent: AppIntent {
    static let title: LocalizedStringResource = "Open"
    static let isDiscoverable = false
    static let openAppWhenRun = true

    @Parameter(title: "Control") var control: String
    @Parameter(title: "Path") var path: String
    @Parameter(title: "Runs action") var runs: Bool

    init() {}
    init(control: String, path: String, runs: Bool) {
        self.control = control
        self.path = path
        self.runs = runs
    }

    @MainActor
    func perform() async throws -> some IntentResult {
        #if !FIRSTLIGHT_QUICK_CONTROLS_EXTENSION
        if runs { await FirstlightQuickControlPresses.run(control, on: nil) }
        // No host, so NativePHP's deep-link router keeps the path as the route.
        if path.hasPrefix("/"), !path.hasPrefix("//"), let url = URL(string: "firstlight-control://" + path) {
            DeepLinkRouter.shared.handle(url: url)
        }
        #endif
        return .result()
    }
}
