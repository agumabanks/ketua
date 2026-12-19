import 'dart:collection';
import 'dart:convert';
import 'dart:math';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'session_manager.dart';

/// Unconfirmed money operations survive navigation, restarts and sign-out.
/// Each account has its own encrypted journal; success retires the request key.
class PendingOperationStore {
  static final instance = PendingOperationStore();
  final FlutterSecureStorage storage;
  Future<void>? _tail;
  PendingOperationStore({this.storage = const FlutterSecureStorage()});

  Future<T> _serial<T>(Future<T> Function() action) {
    final previous = _tail;
    final result =
        previous == null ? Future.sync(action) : previous.then((_) => action());
    late final Future<void> queued;
    queued = result
        .then<void>((_) {}, onError: (Object _, StackTrace __) {})
        .whenComplete(() {
      if (identical(_tail, queued)) _tail = null;
    });
    _tail = queued;
    return result;
  }

  static dynamic _canonical(dynamic value) {
    if (value is Map)
      return SplayTreeMap<String, dynamic>.from(
          value.map((k, v) => MapEntry('$k', _canonical(v))));
    if (value is List) return value.map(_canonical).toList();
    return value;
  }

  Future<PendingOperation> acquire(
          String scope, Map<String, dynamic> payload) =>
      _serial(() async {
        final owner = SessionManager.instance.getUserID();
        if (owner <= 0 || !SessionManager.instance.isAuthenticated)
          throw StateError('Sign in before continuing.');
        final slot = 'ketua_pending_v1_${owner}_${Uri.encodeComponent(scope)}';
        final signature = jsonEncode(_canonical(payload));
        final raw = await storage.read(key: slot);
        final journal = raw == null
            ? <String, dynamic>{}
            : Map<String, dynamic>.from(jsonDecode(raw));
        final key = journal[signature] as String? ?? _uuid();
        journal[signature] = key;
        await storage.write(key: slot, value: jsonEncode(journal));
        if (owner != SessionManager.instance.getUserID() ||
            !SessionManager.instance.isAuthenticated)
          throw StateError('Account changed. Try again.');
        return PendingOperation(slot, signature, key);
      });

  Future<List<PendingOperation>> pending(String scope) => _serial(() async {
        final owner = SessionManager.instance.getUserID();
        if (owner <= 0 || !SessionManager.instance.isAuthenticated) return [];
        final slot = 'ketua_pending_v1_${owner}_${Uri.encodeComponent(scope)}';
        final raw = await storage.read(key: slot);
        if (raw == null ||
            owner != SessionManager.instance.getUserID() ||
            !SessionManager.instance.isAuthenticated) return [];
        final journal = Map<String, String>.from(jsonDecode(raw));
        return journal.entries
            .map((e) => PendingOperation(slot, e.key, e.value))
            .toList();
      });

  Future<void> complete(PendingOperation operation) => _serial(() async {
        final raw = await storage.read(key: operation.slot);
        if (raw == null) return;
        final journal = Map<String, dynamic>.from(jsonDecode(raw));
        if (journal[operation.signature] != operation.key) return;
        journal.remove(operation.signature);
        if (journal.isEmpty) {
          await storage.delete(key: operation.slot);
        } else {
          await storage.write(key: operation.slot, value: jsonEncode(journal));
        }
      });

  static String _uuid() {
    final random = Random.secure();
    final bytes = List.generate(16, (_) => random.nextInt(256));
    bytes[6] = (bytes[6] & 15) | 64;
    bytes[8] = (bytes[8] & 63) | 128;
    final h = bytes.map((b) => b.toRadixString(16).padLeft(2, '0')).join();
    return '${h.substring(0, 8)}-${h.substring(8, 12)}-${h.substring(12, 16)}-${h.substring(16, 20)}-${h.substring(20)}';
  }
}

class PendingOperation {
  final String slot, signature, key;
  const PendingOperation(this.slot, this.signature, this.key);
}
