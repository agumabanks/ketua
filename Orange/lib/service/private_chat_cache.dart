/// Private message bodies and media must never enter saved chat snapshots.
bool privateMessage(Map<String, dynamic> message) =>
    message['view_once'] == true ||
    message['view_once'] == 1 ||
    message['expires_at'] != null ||
    message['reply_ephemeral'] == true;

List<Map<String, dynamic>> persistentChatMessages(Iterable<dynamic> messages) =>
    messages
        .map((m) => Map<String, dynamic>.from(m as Map))
        .where((m) => !privateMessage(m))
        .toList();

bool messageExpired(Map<String, dynamic> message, DateTime serverNow) {
  final deadline = DateTime.tryParse('${message['expires_at']}');
  return deadline != null && !deadline.isAfter(serverNow);
}
