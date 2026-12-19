import 'dart:async';
import 'package:flutter_test/flutter_test.dart';
import 'package:ketua_ui/service/live_media_session.dart';

void main() {
  test('closing waits for startup and disposes exactly once after disconnect',
      () async {
    final startup = Completer<void>(), disconnect = Completer<void>();
    final events = <String>[];
    final session = LiveMediaSession(disconnectResource: () async {
      events.add('disconnect');
      await disconnect.future;
    }, disposeResource: () async {
      events.add('dispose');
    });
    final run = session.run(() async {
      events.add('connecting');
      await startup.future;
      events.add('connected');
    });
    await Future<void>.delayed(Duration.zero);
    final first = session.close();
    final second = session.close();
    expect(identical(first, second), isTrue);
    expect(events, ['connecting']);
    startup.complete();
    await run;
    await Future<void>.delayed(Duration.zero);
    expect(events, ['connecting', 'connected', 'disconnect']);
    disconnect.complete();
    await first;
    expect(events, ['connecting', 'connected', 'disconnect', 'dispose']);
  });
  test('a new room cannot start while the previous room is releasing audio',
      () async {
    final release = Completer<void>();
    final events = <String>[];
    final old = LiveMediaSession(disconnectResource: () async {
      events.add('old disconnected');
    }, disposeResource: () async {
      events.add('old disposing');
      await release.future;
    });
    final next = LiveMediaSession(
        disconnectResource: () async {}, disposeResource: () async {});
    final closing = old.close();
    final starting = next.run(() async {
      events.add('new connected');
    });
    await Future<void>.delayed(Duration.zero);
    expect(events, ['old disconnected', 'old disposing']);
    release.complete();
    await Future.wait([closing, starting]);
    expect(events.last, 'new connected');
    await next.close();
  });
  test(
      'teardown still disposes on disconnect failure and does not block later rooms',
      () async {
    var disposed = false, started = false;
    final old = LiveMediaSession(disconnectResource: () async {
      throw StateError('network gone');
    }, disposeResource: () async {
      disposed = true;
    });
    await expectLater(old.close(), throwsStateError);
    expect(disposed, isTrue);
    final next = LiveMediaSession(
        disconnectResource: () async {}, disposeResource: () async {});
    await next.run(() async {
      started = true;
    });
    expect(started, isTrue);
    await next.close();
  });
}
