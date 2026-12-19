import 'package:flutter/material.dart';
import 'package:ketua_ui/screen/commerce/commerce_api.dart';
import 'package:ketua_ui/service/screen_privacy.dart';

Future<void> showChatPrivacy(BuildContext context, String conversationId,
    Map<String, dynamic> privacy) async {
  final choice = await showModalBottomSheet<int>(
      context: context,
      showDragHandle: true,
      isScrollControlled: true,
      builder: (c) => SafeArea(
              child: SingleChildScrollView(
                  child: Padding(
            padding: const EdgeInsets.fromLTRB(20, 0, 20, 24),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Text('Disappearing messages',
                    style:
                        TextStyle(fontSize: 22, fontWeight: FontWeight.w700)),
                const SizedBox(height: 12),
                const Text(
                    'Both people must agree. Only new texts, photos and videos disappear. Existing history and transaction receipts stay.'),
                const SizedBox(height: 12),
                for (final item in [
                  (0, 'Off'),
                  (86400, '24 hours after reading'),
                  (604800, '7 days after reading')
                ])
                  ListTile(
                      contentPadding: EdgeInsets.zero,
                      title: Text(item.$2),
                      trailing: (privacy['mine'] ?? 0) == item.$1
                          ? const Icon(Icons.check_circle,
                              color: Colors.pinkAccent)
                          : null,
                      onTap: () => Navigator.pop(c, item.$1)),
                const SizedBox(height: 12),
                const Text(
                    'Unread disappearing messages expire after 30 days. Changing this setting does not extend earlier messages.'),
                const Divider(height: 28),
                const Text('Screen capture',
                    style: TextStyle(fontWeight: FontWeight.w700)),
                const SizedBox(height: 8),
                const Text(
                    'Private Snaps and disappearing chats use screen protection where supported. Screenshot alerts depend on the other person’s phone and cannot detect every capture.'),
                if (!ScreenPrivacy.instance.canDetectScreenshots)
                  const Padding(
                      padding: EdgeInsets.only(top: 8),
                      child: Text(
                          'Screenshot alerts are not supported on this phone.')),
              ],
            ),
          ))));
  if (choice == null || !context.mounted) return;
  try {
    final r = await commerceRequest('privacy/chat/settings', body: {
      'conversation_id': conversationId,
      'seconds': choice,
    }).timeout(const Duration(seconds: 12));
    if (r['status'] != true)
      throw StateError(r['message'] ?? 'Could not save.');
    if (context.mounted)
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(
          content: Text(choice == 0
              ? 'Disappearing messages are off.'
              : (r['privacy']?['seconds'] ?? 0) > 0
                  ? 'Disappearing messages are on.'
                  : 'Waiting for the other person to agree.')));
  } catch (_) {
    if (context.mounted)
      ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Could not save. Please try again.')));
  }
}
