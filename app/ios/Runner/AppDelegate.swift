import Flutter
import GoogleMaps
import UIKit

@main
@objc class AppDelegate: FlutterAppDelegate, FlutterImplicitEngineDelegate {
  override func application(
    _ application: UIApplication,
    didFinishLaunchingWithOptions launchOptions: [UIApplication.LaunchOptionsKey: Any]?
  ) -> Bool {
    // Google Maps key comes from Info.plist (MapsApiKey), filled from MAPS_API_KEY in ios/Flutter/Maps.xcconfig
    if let key = AppDelegate.mapsKey {
      GMSServices.provideAPIKey(key)
    }
    return super.application(application, didFinishLaunchingWithOptions: launchOptions)
  }

  /// The Maps key, or nil when the build has none (an unset $(MAPS_API_KEY) or an empty value).
  static var mapsKey: String? {
    guard let key = Bundle.main.object(forInfoDictionaryKey: "MapsApiKey") as? String else { return nil }
    let k = key.trimmingCharacters(in: .whitespacesAndNewlines)
    return k.isEmpty || k.hasPrefix("$(") ? nil : k
  }

  func didInitializeImplicitFlutterEngine(_ engineBridge: FlutterImplicitEngineBridge) {
    GeneratedPluginRegistrant.register(with: engineBridge.pluginRegistry)
    // Dart asks this before opening the map: Google Maps stops the app when it has no key.
    if let registrar = engineBridge.pluginRegistry.registrar(forPlugin: "RabeeConfig") {
      let channel = FlutterMethodChannel(name: "rabee/config", binaryMessenger: registrar.messenger())
      channel.setMethodCallHandler { call, result in
        if call.method == "hasMapsKey" { result(AppDelegate.mapsKey != nil) } else { result(FlutterMethodNotImplemented) }
      }
    }
  }
}
