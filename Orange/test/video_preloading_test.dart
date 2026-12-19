import 'dart:async';
import 'package:flutter_test/flutter_test.dart';
import 'package:video_player/video_player.dart';
import 'package:ketua_ui/screen/short_video_screen/video_player_pool.dart';
import 'package:ketua_ui/screen/short_video_screen/short_video_view_model.dart';
import 'package:ketua_ui/api_provider/api_provider.dart';

class FakePlayer extends VideoPlayerController {
  FakePlayer(Uri uri) : super.networkUrl(uri);
  bool disposed = false;
  @override
  Future<void> initialize() async {
    value = VideoPlayerValue(
        duration: const Duration(seconds: 5), isInitialized: true);
  }

  @override
  Future<void> setLooping(bool looping) async {}
  @override
  Future<void> setVolume(double volume) async {}
  @override
  Future<void> dispose() async {
    disposed = true;
    await super.dispose();
  }
}

class PageApi extends ApiProvider {
  final calls = <int>[];
  Completer<Map<String, dynamic>>? pending;
  @override
  Future<Map<String, dynamic>> shortVideoFeed(
      {int start = 0, int count = 10}) async {
    calls.add(start);
    return pending != null
        ? pending!.future
        : {
            'status': true,
            'data': List.generate(
                20, (i) => {'id': start + i + 1, 'video': '$i.mp4'})
          };
  }
}

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  test(
      'preload window is bounded, reuses neighbours and disposes offscreen players',
      () async {
    final created = <FakePlayer>[];
    final pool = VideoPlayerPool(create: (uri) {
      final player = FakePlayer(uri);
      created.add(player);
      return player;
    });
    final urls =
        List.generate(20, (i) => Uri.parse('https://example.com/$i.mp4'));
    pool.update(urls.take(5).toList());
    await Future<void>.delayed(Duration.zero);
    expect(pool.retainedPlayers, 5);
    final reused = pool.player(urls[3]);
    pool.update(urls.skip(3).take(5).toList());
    await Future<void>.delayed(Duration.zero);
    expect(pool.retainedPlayers, 5);
    expect(pool.player(urls[3]), same(reused));
    expect(created.first.disposed, true);
    pool.update([]);
    expect(pool.retainedPlayers, 0);
    pool.dispose();
    expect(created.every((p) => p.disposed), true);
  });
  test(
      'fetch ahead starts early, coalesces requests and keeps loaded videos on failure',
      () async {
    final api = PageApi();
    final model = ShortVideoViewModel(api: api);
    await model.init();
    expect(model.videos.length, 20);
    model.ensureAhead(12);
    await Future<void>.delayed(Duration.zero);
    expect(model.videos.length, 40);
    api.pending = Completer();
    final first = model.fetchFeed();
    final second = model.fetchFeed();
    expect(identical(first, second), true);
    api.pending!.completeError(StateError('offline'));
    await first;
    expect(model.videos.length, 40);
    expect(model.failed, true);
    expect(api.calls, [0, 20, 40]);
    model.dispose();
  });
}
