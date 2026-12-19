import 'package:flutter_test/flutter_test.dart';
import 'package:ketua_ui/service/live_capture_policy.dart';

void main() {
  test(
      'backgrounding suspends both tracks and preserves a muted microphone on return',
      () {
    final policy = LiveCapturePolicy()..microphone = false;
    expect(policy.publishCamera, true);
    policy.foreground = false;
    expect(policy.publishMicrophone, false);
    expect(policy.publishCamera, false);
    policy.foreground = true;
    expect(policy.publishMicrophone, false);
    expect(policy.publishCamera, true);
    // The same desired state is used when a reconnect creates new tracks.
    policy.camera = false;
    expect(policy.publishMicrophone, false);
    expect(policy.publishCamera, false);
  });
}
