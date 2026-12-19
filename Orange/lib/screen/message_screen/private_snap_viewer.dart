import 'dart:async';
import 'dart:io';
import 'dart:typed_data';
import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;
import 'package:video_player/video_player.dart';
import 'package:ketua_ui/api_provider/api_provider.dart';
import 'package:ketua_ui/screen/commerce/commerce_api.dart';
import 'package:ketua_ui/service/screen_privacy.dart';
import 'package:ketua_ui/service/session_manager.dart';
import 'package:ketua_ui/service/private_media_store.dart';
import 'package:ketua_ui/utils/const_res.dart';

class PrivateSnapViewer extends StatefulWidget {
  final int messageId;
  final String conversationId;
  final bool viewOnce;
  final String? mediaUrl, mediaType;
  final DateTime? deadline;
  const PrivateSnapViewer(
      {super.key,
      required this.messageId,
      required this.conversationId,
      this.viewOnce = true,
      this.mediaUrl,
      this.mediaType,
      this.deadline});
  @override
  State<PrivateSnapViewer> createState() => _PrivateSnapViewerState();
}

class _PrivateSnapViewerState extends State<PrivateSnapViewer>
    with WidgetsBindingObserver {
  final client = http.Client();
  final owner = SessionManager.instance.getUserID();
  PrivacyLease? lease;
  StreamSubscription<String>? captures;
  String? token, error;
  Uint8List? bytes;
  File? videoFile;
  VideoPlayerController? video;
  Timer? timer;
  int remaining = 30;
  bool finished = false;
  final claimAge = Stopwatch();
  bool get claimExpired =>
      widget.viewOnce && claimAge.elapsed >= const Duration(seconds: 90);

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    ScreenPrivacy.instance.addListener(recordingChanged);
    captures = ScreenPrivacy.instance.captures.stream.listen((kind) {
      if (!mounted || ModalRoute.of(context)?.isCurrent != true) return;
      unawaited(commerceRequest('privacy/chat/capture', body: {
        'conversation_id': widget.conversationId,
        'kind': kind,
      }).catchError((_) => <String, dynamic>{}));
      if (!ScreenPrivacy.instance.canBlockCapture) close();
    });
    open();
  }

  void recordingChanged() {
    if (ScreenPrivacy.instance.recording &&
        !ScreenPrivacy.instance.canBlockCapture) close();
  }

  Future<void> open() async {
    try {
      final next = await ScreenPrivacy.instance.protect();
      if (!mounted) {
        await next.release();
        return;
      }
      lease = next;
      if (ScreenPrivacy.instance.recording &&
          !ScreenPrivacy.instance.canBlockCapture) {
        throw StateError('Stop screen recording to open this Snap.');
      }
      Map<String, dynamic> data;
      if (widget.viewOnce) {
        claimAge.start();
        final r = await commerceRequest('privacy/snaps/open',
                body: {'message_id': widget.messageId})
            .timeout(const Duration(seconds: 12));
        if (r['status'] != true)
          throw StateError(r['message'] ?? 'This Snap is unavailable.');
        data = Map<String, dynamic>.from(r['data']);
        token = '${data['token']}';
      } else {
        data = {'media_url': widget.mediaUrl, 'message_type': widget.mediaType};
      }
      if (widget.deadline != null && !widget.deadline!.isAfter(DateTime.now()))
        throw StateError('This message has expired.');
      if (!mounted ||
          finished ||
          owner != SessionManager.instance.getUserID() ||
          claimExpired) {
        closeRemote();
        return;
      }
      final uri = Uri.parse('${data['media_url']}');
      final api = Uri.parse(ConstRes.aBaseUrl);
      if (uri.scheme != 'https' ||
          uri.host != api.host ||
          uri.port != api.port ||
          uri.userInfo.isNotEmpty ||
          !uri.path.startsWith('/api/chat/media/')) {
        throw StateError('This Snap is unavailable.');
      }
      final file = await PrivateMediaStore.download(
          uri,
          {
            ...ApiProvider().authHeaders(),
            'X-Ketua-Privacy': '1',
            if (token != null) 'X-Ketua-Snap': token!,
          },
          client: client,
          maxBytes: 22 * 1024 * 1024);
      videoFile = file;
      if (!mounted ||
          finished ||
          claimExpired ||
          owner != SessionManager.instance.getUserID() ||
          (widget.deadline != null &&
              !widget.deadline!.isAfter(DateTime.now()))) {
        try {
          await file.delete();
        } catch (_) {}
        if (mounted) close();
        return;
      }
      if (data['message_type'] == 'video') {
        final player = VideoPlayerController.file(file);
        video = player;
        await player.initialize();
        if (!mounted || finished) return;
        if (claimExpired) {
          close();
          return;
        }
        await player.setLooping(false);
        await player.play();
        player.addListener(() {
          if (mounted &&
              player.value.isInitialized &&
              player.value.position >= player.value.duration &&
              player.value.duration > Duration.zero) close();
        });
      } else {
        final image = await file.readAsBytes();
        try {
          await file.delete();
        } catch (_) {}
        if (!mounted || finished || claimExpired) {
          image.fillRange(0, image.length, 0);
          if (mounted && !finished) close();
          return;
        }
        bytes = image;
      }
      if (!mounted) return;
      if (claimExpired) {
        close();
        return;
      }
      if (widget.viewOnce)
        remaining = (90 - claimAge.elapsed.inSeconds).clamp(1, 30);
      setState(() {});
      timer = Timer.periodic(const Duration(seconds: 1), (_) {
        if (!mounted) return;
        if (claimExpired ||
            (widget.viewOnce && remaining <= 1) ||
            (widget.deadline != null &&
                !widget.deadline!.isAfter(DateTime.now()))) {
          close();
          return;
        }
        if (widget.viewOnce) setState(() => remaining--);
      });
    } catch (e) {
      if (mounted)
        setState(() => error = e is StateError
            ? '${e.message}'
            : 'Could not open this Snap. Ask them to send it again.');
    }
  }

  void finish() {
    if (finished) return;
    finished = true;
    timer?.cancel();
    client.close();
    closeRemote();
  }

  void closeRemote() {
    if (token != null && owner == SessionManager.instance.getUserID()) {
      unawaited(commerceRequest('privacy/snaps/close', body: {
        'message_id': widget.messageId,
        'token': token,
      })
          .timeout(const Duration(seconds: 5))
          .catchError((_) => <String, dynamic>{}));
    }
  }

  void close() {
    if (finished) return;
    finish();
    if (mounted) {
      setState(() {});
      if (ModalRoute.of(context)?.isCurrent == true)
        Navigator.of(context).pop();
    }
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state != AppLifecycleState.resumed) close();
  }

  @override
  void dispose() {
    finish();
    WidgetsBinding.instance.removeObserver(this);
    ScreenPrivacy.instance.removeListener(recordingChanged);
    captures?.cancel();
    final player = video;
    final file = videoFile;
    unawaited(() async {
      await player?.dispose();
      if (file != null) {
        try {
          await file.delete();
        } catch (_) {}
      }
    }());
    final image = bytes;
    if (image != null) {
      unawaited(MemoryImage(image)
          .evict()
          .then((_) => image.fillRange(0, image.length, 0)));
    }
    final protection = lease;
    if (protection != null)
      unawaited(Future<void>.delayed(
              const Duration(milliseconds: 150), protection.release)
          .catchError((_) {}));
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => Scaffold(
        backgroundColor: Colors.black,
        appBar: AppBar(
            backgroundColor: Colors.black,
            leading:
                IconButton(onPressed: close, icon: const Icon(Icons.close)),
            title: Text(widget.viewOnce ? 'View once' : 'Private media'),
            actions: [
              if (widget.viewOnce)
                Center(
                    child: Padding(
                        padding: const EdgeInsets.only(right: 20),
                        child: Text('$remaining s')))
            ]),
        body: Center(
            child: finished
                ? const SizedBox.shrink()
                : error != null
                    ? Padding(
                        padding: const EdgeInsets.all(24),
                        child: Text(error!, textAlign: TextAlign.center))
                    : video?.value.isInitialized == true
                        ? AspectRatio(
                            aspectRatio: video!.value.aspectRatio,
                            child: VideoPlayer(video!))
                        : bytes != null
                            ? InteractiveViewer(
                                child: Image.memory(bytes!,
                                    gaplessPlayback: false,
                                    errorBuilder: (_, __, ___) =>
                                        const Text('Snap unavailable.')))
                            : const CircularProgressIndicator()),
      );
}
