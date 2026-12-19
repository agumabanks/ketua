import 'dart:async';
import 'package:flutter/foundation.dart';
import 'package:video_player/video_player.dart';

/// Keeps the active video, three ahead and one behind ready without retaining
/// a player for every video the user has scrolled through.
class VideoPlayerPool extends ChangeNotifier {
  VideoPlayerPool({VideoPlayerController Function(Uri)? create})
      : _create = create ?? VideoPlayerController.networkUrl;
  final VideoPlayerController Function(Uri) _create;
  final Map<Uri, VideoPlayerController> _players = {};
  final Set<Uri> _failed = {};
  List<Uri> _wanted = [];
  bool _working = false, _closed = false;
  VideoPlayerController? player(Uri? uri) => _players[uri];
  bool failed(Uri? uri) => _failed.contains(uri);
  int get retainedPlayers => _players.length;

  void update(List<Uri> priority) {
    _wanted = priority.toSet().take(5).toList();
    for (final uri in _players.keys.toList()) {
      if (!_wanted.contains(uri)) {
        final old = _players.remove(uri)!;
        unawaited(old.dispose());
      }
    }
    _failed.removeWhere((uri) => !_wanted.contains(uri));
    unawaited(_prepare());
  }

  Future<void> retry(Uri uri) async {
    _failed.remove(uri);
    await _players.remove(uri)?.dispose();
    if (!_closed) {
      notifyListeners();
      await _prepare();
    }
  }

  Future<void> _prepare() async {
    if (_working || _closed) return;
    _working = true;
    try {
      while (!_closed) {
        final missing = _wanted.where(
            (uri) => !_players.containsKey(uri) && !_failed.contains(uri));
        if (missing.isEmpty) break;
        final uri = missing.first;
        final controller = _create(uri);
        _players[uri] = controller;
        try {
          await controller.initialize().timeout(const Duration(seconds: 15));
          if (_closed || _players[uri] != controller) continue;
          await controller.setLooping(true);
          await controller.setVolume(0);
        } catch (_) {
          if (!_closed && _players[uri] == controller) {
            _players.remove(uri);
            _failed.add(uri);
            await controller.dispose();
          }
        }
        if (!_closed) notifyListeners();
      }
    } finally {
      _working = false;
    }
  }

  @override
  void dispose() {
    _closed = true;
    for (final controller in _players.values) {
      unawaited(controller.dispose());
    }
    _players.clear();
    super.dispose();
  }
}
