import 'dart:async';

import 'package:flutter/material.dart';
import 'package:ketua_ui/service/screen_privacy.dart';

/// Acquires protection before rendering content. Nested private routes retain
/// their own leases, so closing a sheet cannot expose an underlying live.
class ProtectedContent extends StatefulWidget {
  final Widget child;
  final bool enabled, requireCaptureBlocking;
  const ProtectedContent({
    super.key,
    required this.child,
    this.enabled = true,
    this.requireCaptureBlocking = false,
  });
  @override
  State<ProtectedContent> createState() => _ProtectedContentState();
}

class _ProtectedContentState extends State<ProtectedContent> {
  PrivacyLease? lease;
  bool ready = false, failed = false;
  int generation = 0;
  @override
  void initState() {
    super.initState();
    update();
  }

  @override
  void didUpdateWidget(ProtectedContent old) {
    super.didUpdateWidget(old);
    if (old.enabled != widget.enabled) update();
  }

  Future<void> update() async {
    final current = ++generation;
    if (!widget.enabled) {
      final old = lease;
      lease = null;
      if (mounted) setState(() => ready = false);
      if (old != null)
        await Future<void>.delayed(
          const Duration(milliseconds: 150),
          old.release,
        ).catchError((_) {});
      return;
    }
    try {
      final next = await ScreenPrivacy.instance.protect();
      if (!mounted || current != generation) {
        await next.release();
        return;
      }
      if (widget.requireCaptureBlocking &&
          !ScreenPrivacy.instance.canBlockCapture) {
        await next.release();
        throw StateError('Capture blocking is required.');
      }
      lease = next;
      setState(() {
        ready = true;
        failed = false;
      });
    } catch (_) {
      if (mounted)
        setState(() {
          failed = true;
          ready = false;
        });
    }
  }

  @override
  void dispose() {
    generation++;
    final old = lease;
    // Keep the old surface protected through the navigation frame.
    if (old != null)
      unawaited(
        Future<void>.delayed(
          const Duration(milliseconds: 150),
          old.release,
        ).catchError((_) {}),
      );
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    if (!widget.enabled) return widget.child;
    return ListenableBuilder(
      listenable: ScreenPrivacy.instance,
      builder: (_, __) {
        final captured =
            ScreenPrivacy.instance.recording &&
            !ScreenPrivacy.instance.canBlockCapture;
        if (ready && !captured) return widget.child;
        return Scaffold(
          appBar: AppBar(title: const Text('Private content')),
          body: Center(
            child: Padding(
              padding: const EdgeInsets.all(24),
              child: failed
                  ? Column(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        const Icon(Icons.lock_outline, size: 40),
                        const SizedBox(height: 16),
                        const Text('Could not turn on screen protection.'),
                        TextButton(
                          onPressed: update,
                          child: const Text('Retry'),
                        ),
                      ],
                    )
                  : captured
                  ? const Text('Stop screen recording to continue.')
                  : const CircularProgressIndicator(),
            ),
          ),
        );
      },
    );
  }
}
