import 'dart:async';
import 'package:connectivity_plus/connectivity_plus.dart';
import 'package:flutter/foundation.dart';
import 'package:http/http.dart' as http;
import 'package:ketua_ui/utils/const_res.dart';

enum ConnectionHealth { online, noNetwork, unreachable }

class ConnectionMonitor extends ChangeNotifier {
  static final instance = ConnectionMonitor();
  final Future<List<ConnectivityResult>> Function() interfaces;
  final Future<bool> Function() probe;
  final Stream<List<ConnectivityResult>> changes;
  ConnectionMonitor(
      {Future<List<ConnectivityResult>> Function()? interfaces,
      Future<bool> Function()? probe,
      Stream<List<ConnectivityResult>>? changes})
      : interfaces = interfaces ?? (() => Connectivity().checkConnectivity()),
        probe = probe ?? _probe,
        changes = changes ?? Connectivity().onConnectivityChanged;
  ConnectionHealth health = ConnectionHealth.online;
  bool checking = false, _disposed = false, _started = false;
  int _failures = 0, _generation = 0;
  StreamSubscription<List<ConnectivityResult>>? _subscription;
  Timer? _timer, _retry;
  Future<void>? _inFlight;
  static Future<bool> _probe() async {
    final uri = Uri.parse(ConstRes.aBaseUrl)
        .resolve('../connectivity-check.txt')
        .replace(
            queryParameters: {'t': '${DateTime.now().millisecondsSinceEpoch}'});
    final client = http.Client();
    try {
      final r = await client.get(uri, headers: {
        'Cache-Control': 'no-cache'
      }).timeout(const Duration(seconds: 4));
      return r.statusCode == 200 && r.body.trim() == 'KETUA_CONNECTED_V1';
    } catch (_) {
      return false;
    } finally {
      client.close();
    }
  }

  void start() {
    if (_started || _disposed) return;
    _started = true;
    _subscription = changes.listen((types) {
      _generation++;
      if (types.isEmpty || types.every((t) => t == ConnectivityResult.none)) {
        _failures = 0;
        _set(ConnectionHealth.noNetwork);
      } else {
        final previous = _inFlight;
        if (previous != null) {
          unawaited(previous.whenComplete(check));
        } else {
          unawaited(check());
        }
      }
    }, onError: (_) {
      unawaited(check());
    });
    _timer = Timer.periodic(const Duration(seconds: 15), (_) => check());
    unawaited(check());
  }

  void suspend() {
    _timer?.cancel();
    _retry?.cancel();
    _subscription?.cancel();
    _subscription = null;
    _started = false;
    _generation++;
  }

  void _set(ConnectionHealth value) {
    if (_disposed) return;
    health = value;
    notifyListeners();
  }

  Future<void> check() {
    if (_disposed) return Future.value();
    return _inFlight ??= _check().whenComplete(() => _inFlight = null);
  }

  Future<void> _check() async {
    final generation = _generation;
    checking = true;
    if (!_disposed) notifyListeners();
    try {
      List<ConnectivityResult> types;
      try {
        types = await interfaces();
      } catch (_) {
        types = [ConnectivityResult.other];
      }
      if (_disposed || generation != _generation) return;
      if (types.isEmpty || types.every((t) => t == ConnectivityResult.none)) {
        _failures = 0;
        _set(ConnectionHealth.noNetwork);
        return;
      }
      bool ok;
      try {
        ok = await probe();
      } catch (_) {
        ok = false;
      }
      if (_disposed || generation != _generation) return;
      if (ok) {
        _failures = 0;
        _set(ConnectionHealth.online);
      } else if (++_failures >= 2) {
        _set(ConnectionHealth.unreachable);
      } else {
        _retry?.cancel();
        _retry = Timer(const Duration(seconds: 1), () => check());
      }
    } finally {
      checking = false;
      if (!_disposed) notifyListeners();
    }
  }

  @override
  void dispose() {
    _disposed = true;
    suspend();
    super.dispose();
  }
}
