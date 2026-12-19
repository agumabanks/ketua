import 'package:flutter/material.dart';
import 'package:ketua_ui/screen/commerce/commerce_api.dart';

class ActiveSessionsScreen extends StatefulWidget {
  const ActiveSessionsScreen({super.key});
  @override
  State<ActiveSessionsScreen> createState() => _SessionsState();
}

class _SessionsState extends State<ActiveSessionsScreen> {
  List<dynamic> sessions = [];
  bool busy = false;
  String? error;
  @override
  void initState() {
    super.initState();
    load();
  }

  Future<void> load() async {
    setState(() {
      busy = true;
      error = null;
    });
    try {
      final response = await commerceRequest('auth/sessions');
      if (response['status'] != true) throw StateError('Unavailable');
      if (mounted) setState(() => sessions = response['data'] ?? []);
    } catch (_) {
      if (mounted)
        setState(() => error = 'Unable to load sessions. Try again.');
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  Future<void> revoke() async {
    final yes = await showDialog<bool>(
        context: context,
        builder: (context) => AlertDialog(
                title: const Text('Sign out other sessions?'),
                content: const Text('This device will stay signed in.'),
                actions: [
                  TextButton(
                      onPressed: () => Navigator.pop(context, false),
                      child: const Text('Cancel')),
                  FilledButton(
                      onPressed: () => Navigator.pop(context, true),
                      child: const Text('Sign out others'))
                ]));
    if (yes != true || !mounted) return;
    setState(() => busy = true);
    try {
      final response = await commerceRequest('auth/sessions/revoke', body: {});
      if (response['status'] != true) throw StateError('Unavailable');
      await load();
    } catch (_) {
      if (mounted)
        setState(() {
          error = 'Unable to revoke sessions. Try again.';
          busy = false;
        });
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
      appBar: AppBar(title: const Text('Signed-in sessions')),
      body: ListView(padding: const EdgeInsets.all(20), children: [
        if (busy) const LinearProgressIndicator(),
        if (error != null)
          TextButton(onPressed: busy ? null : load, child: Text(error!)),
        for (final session in sessions)
          ListTile(
              leading: const Icon(Icons.phone_android),
              title: Text(session['current'] == true
                  ? 'This session'
                  : 'Another session'),
              subtitle: Text(
                  'Last active: ${session['last_used_at'] ?? session['created_at'] ?? "Unknown"}')),
        FilledButton(
            onPressed: busy ? null : revoke,
            child: const Text('Sign out other sessions')),
      ]));
}
