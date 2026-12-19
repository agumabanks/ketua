import UIKit
import Flutter
import Firebase
import flutter_local_notifications
import app_links


@main
@objc class AppDelegate: FlutterAppDelegate {
  private var privacyChannel: FlutterMethodChannel?
  private var privacyProtected = false
  private var privacyWatching = false
  private var privacyInactive = false
  private var privacyObservers: [NSObjectProtocol] = []
  private var privacyCover: UIView?
  private func privacyStatus() -> [String: Bool] {
    return ["can_block_capture": false, "can_detect_screenshots": true,
      "can_detect_recording": true, "recording": UIScreen.main.isCaptured,
      "secured": privacyProtected]
  }
  private func updatePrivacyCover() {
    let hidden = privacyProtected &&
      (privacyInactive || UIApplication.shared.applicationState != .active || UIScreen.main.isCaptured)
    if hidden, let host = window {
      if privacyCover == nil {
        let cover = UIView(frame: host.bounds)
        cover.backgroundColor = .black
        cover.autoresizingMask = [.flexibleWidth, .flexibleHeight]
        let label = UILabel(frame: cover.bounds.insetBy(dx: 24, dy: 24))
        label.text = "Private content"
        label.textColor = .white
        label.textAlignment = .center
        label.autoresizingMask = [.flexibleWidth, .flexibleHeight]
        cover.addSubview(label)
        host.addSubview(cover)
        privacyCover = cover
      }
    } else { privacyCover?.removeFromSuperview(); privacyCover = nil }
  }
  private func configurePrivacy(_ controller: FlutterViewController) {
    privacyChannel = FlutterMethodChannel(name: "ketua/privacy", binaryMessenger: controller.binaryMessenger)
    privacyChannel?.setMethodCallHandler { [weak self] call, result in
      guard let self = self else { result(FlutterMethodNotImplemented); return }
      let args = call.arguments as? [String: Any] ?? [:]
      switch call.method {
      case "secure": self.privacyProtected = args["enabled"] as? Bool == true; self.updatePrivacyCover()
      case "watch": self.privacyWatching = args["enabled"] as? Bool == true
      case "status": break
      default: result(FlutterMethodNotImplemented); return
      }
      result(self.privacyStatus())
    }
    privacyObservers.append(NotificationCenter.default.addObserver(
      forName: UIApplication.userDidTakeScreenshotNotification, object: nil, queue: .main) { [weak self] _ in
        guard let self = self, self.privacyWatching || self.privacyProtected else { return }
        self.privacyChannel?.invokeMethod("capture", arguments: ["kind": "screenshot"])
    })
    privacyObservers.append(NotificationCenter.default.addObserver(
      forName: UIScreen.capturedDidChangeNotification, object: nil, queue: .main) { [weak self] _ in
        guard let self = self else { return }
        self.updatePrivacyCover()
        self.privacyChannel?.invokeMethod("recordingState", arguments: ["recording": UIScreen.main.isCaptured])
        if UIScreen.main.isCaptured && self.privacyWatching {
          self.privacyChannel?.invokeMethod("capture", arguments: ["kind": "recording"])
        }
    })
    for name in [UIApplication.willResignActiveNotification, UIApplication.didBecomeActiveNotification] {
      privacyObservers.append(NotificationCenter.default.addObserver(forName: name, object: nil, queue: .main) { [weak self] note in
        self?.privacyInactive = note.name == UIApplication.willResignActiveNotification
        self?.updatePrivacyCover()
      })
    }
  }
  deinit { for observer in privacyObservers { NotificationCenter.default.removeObserver(observer) } }
  override func application(
    _ application: UIApplication,
    didFinishLaunchingWithOptions launchOptions: [UIApplication.LaunchOptionsKey: Any]?
  ) -> Bool {
    FirebaseApp.configure()
    // This is required to make any communication available in the action isolate.
    FlutterLocalNotificationsPlugin.setPluginRegistrantCallback { (registry) in
        GeneratedPluginRegistrant.register(with: registry)
    }

    if #available(iOS 10.0, *) {
      UNUserNotificationCenter.current().delegate = self as UNUserNotificationCenterDelegate
    }
    GeneratedPluginRegistrant.register(with: self)
    if let controller = window?.rootViewController as? FlutterViewController { configurePrivacy(controller) }
    if let url = AppLinks.shared.getLink(launchOptions: launchOptions) {
                      // We have a link, propagate it to your Flutter app or not
                      AppLinks.shared.handleLink(url: url)
                    }
    return super.application(application, didFinishLaunchingWithOptions: launchOptions)
  }
}
