import 'dart:async';
import 'dart:io';
import 'package:path_provider/path_provider.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/services.dart';

class ScreenPrivacy extends ChangeNotifier {
  static final instance = ScreenPrivacy();
  static const channel = MethodChannel('ketua/privacy');
  final captures = StreamController<String>.broadcast(sync: true);
  bool canBlockCapture = false,
      canDetectScreenshots = false,
      canDetectRecording = false,
      recording = false;
  int _protected = 0, _watchers = 0;
  Future<void> _queue = Future.value();
  Future<void>? _initializing;

  Future<void> initialize() =>
      _initializing ??= _initialize().catchError((Object e) {
        _initializing = null;
        throw e;
      });
  Future<void> _initialize() async {
    try {
      final directory = await getTemporaryDirectory();
      await for (final file in directory.list()) {
        if (file is File &&
            file.uri.pathSegments.last.startsWith('ketua-snap-')) {
          try {
            await file.delete();
          } catch (_) {}
        }
      }
    } catch (_) {}
    channel.setMethodCallHandler((call) async {
      final data = Map<String, dynamic>.from(call.arguments as Map? ?? {});
      if (call.method == 'capture') {
        final kind = data['kind'];
        if (kind == 'screenshot' || kind == 'recording') captures.add(kind);
      } else if (call.method == 'recordingState') {
        recording = data['recording'] == true;
        notifyListeners();
      }
    });
    _apply(await channel.invokeMapMethod<String, dynamic>('status') ?? {});
  }

  void _apply(Map<String, dynamic> data) {
    canBlockCapture = data['can_block_capture'] == true;
    canDetectScreenshots = data['can_detect_screenshots'] == true;
    canDetectRecording = data['can_detect_recording'] == true;
    recording = data['recording'] == true;
    notifyListeners();
  }

  Future<void> _set(String method, bool enabled) {
    final next = _queue.catchError((_) {}).then((_) async {
      final data = await channel
          .invokeMapMethod<String, dynamic>(method, {'enabled': enabled});
      if (data == null) throw StateError('Privacy protection is unavailable.');
      _apply(data);
    });
    _queue = next;
    return next;
  }

  Future<PrivacyLease> protect() async {
    await initialize();
    _protected++;
    try {
      await _set('secure', true);
    } catch (_) {
      _protected--;
      rethrow;
    }
    return PrivacyLease(() async {
      _protected--;
      if (_protected == 0) await _set('secure', false);
    });
  }

  Future<PrivacyLease> watch() async {
    await initialize();
    _watchers++;
    try {
      await _set('watch', true);
    } catch (_) {
      _watchers--;
      rethrow;
    }
    return PrivacyLease(() async {
      _watchers--;
      if (_watchers == 0) await _set('watch', false);
    });
  }
}

class PrivacyLease {
  final Future<void> Function() _release;
  bool _released = false;
  PrivacyLease(this._release);
  Future<void> release() async {
    if (_released) return;
    _released = true;
    await _release();
  }
}
