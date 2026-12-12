import Foundation

/// Runs a control's PHP action in the app. iOS launches the app in the background to run a
/// LiveActivityIntent, so PHP boots here when the app is closed. When PHP can't start, the press is
/// queued and PHP takes the queue on the next launch.
enum FirstlightQuickControlPresses {
    private static let resultPrefix = "quick-controls-result:"
    private static let runLock = NSLock()

    static func run(_ id: String, on: Bool?) async {
        let pressId = UUID().uuidString.lowercased()
        let at = Int(Date().timeIntervalSince1970 * 1000)
        let onArg = on.map { $0 ? "1" : "0" } ?? ""

        let output: String? = await withCheckedContinuation { continuation in
            DispatchQueue.global(qos: .userInitiated).async {
                continuation.resume(returning: runLock.withLock {
                    NativePHPApp.runArtisan("quick-controls:run --control=\(id) --on=\(onArg) --id=\(pressId) --at=\(at)", timeout: 10)
                })
            }
        }

        guard let output else {
            FirstlightQuickControlStore.queue(id, on: on)
            return
        }

        guard let line = output.split(whereSeparator: \.isNewline).last(where: { $0.hasPrefix(resultPrefix) }),
              let data = line.dropFirst(resultPrefix.count).data(using: .utf8),
              let result = try? JSONSerialization.jsonObject(with: data) as? [String: Any],
              result["ran"] as? Bool == true,
              let state = result["state"] as? [String: Any] else {
            DebugLogger.shared.log("⚡️ quick-controls: \(id) failed: \(output.suffix(300))")
            return
        }

        FirstlightQuickControlStore.set(id, .init(on: state["on"] as? Bool ?? false, status: state["status"] as? String))
    }
}

/// Bridge functions called from PHP through nativephp_call().
enum QuickControlsFunctions {
    /// QuickControls.Set {"id", "state": {"on", "status"}}
    class Set: BridgeFunction {
        func execute(parameters: [String: Any]) throws -> [String: Any] {
            guard let id = parameters["id"] as? String, !id.isEmpty, let state = parameters["state"] as? [String: Any] else {
                return BridgeResponse.error(code: "invalid_payload", message: "id and state are required")
            }
            FirstlightQuickControlStore.set(id, .init(on: state["on"] as? Bool ?? false, status: state["status"] as? String))
            return BridgeResponse.success(data: ["set": true])
        }
    }

    /// QuickControls.Get {"id"} -> {"state"}
    class Get: BridgeFunction {
        func execute(parameters: [String: Any]) throws -> [String: Any] {
            let value = FirstlightQuickControlStore.value(parameters["id"] as? String ?? "")
            var state: [String: Any] = ["on": value.on]
            state["status"] = value.status
            return BridgeResponse.success(data: ["state": state])
        }
    }

    /// QuickControls.TakeQueued {} -> {"presses"}, oldest first, emptying the queue.
    class TakeQueued: BridgeFunction {
        func execute(parameters: [String: Any]) throws -> [String: Any] {
            BridgeResponse.success(data: ["presses": FirstlightQuickControlStore.takeAll()])
        }
    }
}
