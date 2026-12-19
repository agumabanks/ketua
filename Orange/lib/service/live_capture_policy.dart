/// Keep the host's choices separate from temporary background suspension.
/// Reconnecting must never silently turn a deliberately muted microphone on.
class LiveCapturePolicy {
  bool microphone = true, camera = true, foreground = true;
  bool get publishMicrophone => foreground && microphone;
  bool get publishCamera => foreground && camera;
}
