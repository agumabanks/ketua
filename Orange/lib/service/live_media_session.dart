import 'dart:async';

/// Native media resources must finish teardown before another session starts.
/// In particular, a departing room must not stop a new room's audio recorder.
class LiveMediaSession {
  static Future<void> _barrier = Future.value();
  final Future<void> Function() disconnectResource, disposeResource;
  Future<void>? _close;
  bool closing = false;
  LiveMediaSession(
      {required this.disconnectResource, required this.disposeResource});
  static Future<T> _serial<T>(Future<T> Function() action) {
    final result = _barrier.then((_) => action());
    _barrier = result.then<void>((_) {}, onError: (Object _, StackTrace __) {});
    return result;
  }

  Future<void> run(Future<void> Function() action) {
    if (closing) return Future.value();
    return _serial(() async {
      if (!closing) await action();
    });
  }

  Future<void> disconnect() => run(disconnectResource);
  Future<void> close() {
    closing = true;
    return _close ??= _serial(() async {
      try {
        await disconnectResource();
      } finally {
        await disposeResource();
      }
    });
  }
}
