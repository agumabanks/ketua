import 'dart:io';
import 'package:audioplayers/audioplayers.dart';
import 'package:flutter/services.dart';

class VipArrivalSound {
  AudioPlayer? _player;
  Future<void> play() async {
    try {
      if (!Platform.isAndroid) {
        await SystemSound.play(SystemSoundType.alert);
        return;
      }
      final player = _player ??= AudioPlayer();
      await player.setAudioContext(AudioContext(
          android: const AudioContextAndroid(
              audioFocus: AndroidAudioFocus.none,
              usageType: AndroidUsageType.notificationEvent,
              contentType: AndroidContentType.sonification)));
      await player.play(AssetSource('audio/vip_arrival.wav'),
          volume: .9, mode: PlayerMode.lowLatency);
    } catch (_) {
      await HapticFeedback.heavyImpact();
    }
  }

  Future<void> dispose() async {
    await _player?.dispose();
  }
}
