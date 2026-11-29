import Foundation
import UIKit

enum NotificationCaptureFunctions {

    class OpenNotificationAccessSettings: BridgeFunction {
        func execute(parameters: [String: Any]) throws -> [String: Any] {
            // Notification listener access is Android-only.
            return BridgeResponse.success(data: [
                "opened": false,
                "supported": false,
                "message": "Notification auto-capture is Android-only"
            ])
        }
    }

    class GetStatus: BridgeFunction {
        func execute(parameters: [String: Any]) throws -> [String: Any] {
            return BridgeResponse.success(data: [
                "status": "unsupported",
                "notification_access": false,
                "version": "1.0.0"
            ])
        }
    }

    class ClearDiagnostics: BridgeFunction {
        func execute(parameters: [String: Any]) throws -> [String: Any] {
            return BridgeResponse.success(data: ["cleared": false, "supported": false])
        }
    }

    class Ingest: BridgeFunction {
        func execute(parameters: [String: Any]) throws -> [String: Any] {
            return BridgeResponse.success(data: [
                "result": "",
                "supported": false
            ])
        }
    }
}
