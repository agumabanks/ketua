import 'dart:async';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:video_player/video_player.dart';
import 'package:ketua_ui/common/button/app_back_button.dart';
import 'package:ketua_ui/common/protected_content.dart';
import 'package:ketua_ui/service/session_manager.dart';

import 'commerce_api.dart';

/// Paid media never mounts until native screen protection is active.
class PaidMediaViewer extends StatelessWidget {
  final File file;
  final int contentId, ownerId;
  final String title, mime, accessMark;
  const PaidMediaViewer({
    super.key,
    required this.file,
    required this.contentId,
    required this.ownerId,
    required this.title,
    required this.mime,
    required this.accessMark,
  });
  @override
  Widget build(BuildContext context) => ProtectedContent(
        requireCaptureBlocking: Platform.isAndroid,
        child: _PaidPlayback(viewer: this),
      );
}

class _PaidPlayback extends StatefulWidget {
  final PaidMediaViewer viewer;
  const _PaidPlayback({required this.viewer});
  @override
  State<_PaidPlayback> createState() => _PaidPlaybackState();
}

class _PaidPlaybackState extends State<_PaidPlayback>
    with WidgetsBindingObserver {
  VideoPlayerController? video;
  Timer? refresh, moveMark;
  bool visible = true, checking = false;
  String? error;
  int position = 0, checkGeneration = 0;
  bool get ownSession =>
      SessionManager.instance.isAuthenticated &&
      SessionManager.instance.getUserID() == widget.viewer.ownerId;
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    if (!widget.viewer.mime.startsWith('image/')) {
      video = VideoPlayerController.file(widget.viewer.file);
      unawaited(initializeVideo());
    }
    refresh = Timer.periodic(const Duration(seconds: 45), (_) => validate());
    moveMark = Timer.periodic(const Duration(seconds: 8), (_) {
      if (mounted && visible) setState(() => position = (position + 1) % 4);
    });
  }

  Future<void> initializeVideo() async {
    try {
      await video!.initialize().timeout(const Duration(seconds: 20));
      if (mounted) setState(() {});
    } catch (_) {
      if (mounted)
        setState(
          () => error =
              'This video could not be played. Your purchase is retained.',
        );
    }
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) {
      unawaited(validate());
    } else {
      checkGeneration++;
      unawaited(video?.pause() ?? Future.value());
      if (mounted) setState(() => visible = false);
    }
  }

  Future<void> validate() async {
    if (!mounted ||
        checking ||
        WidgetsBinding.instance.lifecycleState != AppLifecycleState.resumed)
      return;
    if (!ownSession) {
      setState(() {
        visible = false;
        error = 'Sign in again to view this content.';
      });
      return;
    }
    checking = true;
    final generation = ++checkGeneration;
    try {
      final r = await commerceRequest(
        'premium/content/${widget.viewer.contentId}/access',
      );
      if (!mounted || generation != checkGeneration) return;
      if (r['status'] != true ||
          r['access_mark'] != widget.viewer.accessMark ||
          !ownSession) {
        throw StateError('Access changed');
      }
      setState(() {
        visible = true;
        error = null;
      });
      if (video != null && !video!.value.isInitialized) await initializeVideo();
    } catch (_) {
      unawaited(video?.pause() ?? Future.value());
      if (mounted && generation == checkGeneration)
        setState(() {
          visible = false;
          error =
              'Unable to confirm access. Connect and try again. Your purchase is retained.';
        });
    } finally {
      checking = false;
      if (mounted &&
          generation != checkGeneration &&
          WidgetsBinding.instance.lifecycleState == AppLifecycleState.resumed) {
        unawaited(validate());
      }
    }
  }

  @override
  void dispose() {
    checkGeneration++;
    WidgetsBinding.instance.removeObserver(this);
    refresh?.cancel();
    moveMark?.cancel();
    unawaited(video?.dispose() ?? Future.value());
    // Evict decoded pixels as well as deleting the private temporary file.
    unawaited(
      ResizeImage.resizeIfNeeded(
        1600,
        null,
        FileImage(widget.viewer.file),
      ).evict(),
    );
    super.dispose();
  }

  // Bind the mark to the media rectangle, so cropping letterbox bars cannot remove it.
  Widget marked(Widget child) => Stack(alignment: Alignment.center, children: [
        child,
        Positioned.fill(
            child: ExcludeSemantics(
                child: IgnorePointer(
          child: Align(
            alignment: [
              const Alignment(-.8, -.55),
              const Alignment(.8, .3),
              const Alignment(-.7, .55),
              const Alignment(.6, -.3),
            ][position],
            child: Transform.rotate(
              angle: -.15,
              child: Container(
                padding: const EdgeInsets.symmetric(
                  horizontal: 8,
                  vertical: 4,
                ),
                decoration: BoxDecoration(
                  color: Colors.black26,
                  borderRadius: BorderRadius.circular(4),
                ),
                child: Text(
                  'KETUA · ${widget.viewer.accessMark}',
                  style: const TextStyle(
                    color: Colors.white54,
                    fontSize: 11,
                    letterSpacing: .7,
                  ),
                ),
              ),
            ),
          ),
        ))),
      ]);

  @override
  Widget build(BuildContext context) => Scaffold(
        backgroundColor: Colors.black,
        appBar: AppBar(
          leading: const AppBackButton(),
          title: Text(widget.viewer.title),
          actions: const [
            Padding(
              padding: EdgeInsets.only(right: 18),
              child: Icon(Icons.lock_outline, size: 19),
            ),
          ],
        ),
        body: error != null
            ? Center(
                child: Padding(
                  padding: const EdgeInsets.all(24),
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Text(error!, textAlign: TextAlign.center),
                      TextButton(
                        onPressed: checking ? null : validate,
                        child: const Text('Try again'),
                      ),
                    ],
                  ),
                ),
              )
            : !visible
                ? const Center(
                    child: Icon(Icons.lock_outline, color: Colors.white54))
                : Stack(
                    fit: StackFit.expand,
                    children: [
                      Center(
                        child: widget.viewer.mime.startsWith('image/')
                            ? InteractiveViewer(
                                child: Center(
                                    child: marked(Image.file(
                                  widget.viewer.file,
                                  cacheWidth: 1600,
                                  errorBuilder: (_, __, ___) => const Text(
                                      'This image could not be opened.'),
                                ))),
                              )
                            : video!.value.isInitialized
                                ? marked(AspectRatio(
                                    aspectRatio: video!.value.aspectRatio,
                                    child: VideoPlayer(video!),
                                  ))
                                : const CircularProgressIndicator(),
                      ),
                      if (video?.value.isInitialized == true)
                        Align(
                          alignment: Alignment.bottomCenter,
                          child: SafeArea(
                            child: Padding(
                              padding: const EdgeInsets.only(bottom: 20),
                              child: ValueListenableBuilder<VideoPlayerValue>(
                                valueListenable: video!,
                                builder: (_, value, __) =>
                                    IconButton.filledTonal(
                                  tooltip: value.isPlaying ? 'Pause' : 'Play',
                                  onPressed: () => value.isPlaying
                                      ? video!.pause()
                                      : video!.play(),
                                  icon: Icon(
                                    value.isPlaying
                                        ? Icons.pause
                                        : Icons.play_arrow,
                                  ),
                                ),
                              ),
                            ),
                          ),
                        ),
                    ],
                  ),
      );
}
