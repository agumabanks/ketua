import 'dart:async';
import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:ketua_ui/screen/commerce/commerce_api.dart';
import 'package:ketua_ui/screen/explore_screen/events_hub_screen.dart';
import 'package:ketua_ui/screen/profile_screen/provider_services_screen.dart';
import 'package:ketua_ui/screen/profile_screen/earnings_withdrawal_screen.dart';
import 'package:ketua_ui/service/session_manager.dart';

Future<void> requestLiveFromChat(
        BuildContext context, int recipient, String name) =>
    showModalBottomSheet<void>(
        context: context,
        isScrollControlled: true,
        showDragHandle: true,
        builder: (_) => _RequestLive(recipient: recipient, name: name));
Future<void> viewLiveEventRequest(BuildContext context, String id) =>
    showModalBottomSheet<void>(
        context: context,
        isScrollControlled: true,
        showDragHandle: true,
        builder: (_) => _LiveRequestDetails(id: id));

class _RequestLive extends StatefulWidget {
  final int recipient;
  final String name;
  const _RequestLive({required this.recipient, required this.name});
  @override
  State<_RequestLive> createState() => _RequestLiveState();
}

class _RequestLiveState extends State<_RequestLive> {
  final topic = TextEditingController(), note = TextEditingController();
  bool busy = false;
  String? error;
  @override
  void dispose() {
    topic.dispose();
    note.dispose();
    super.dispose();
  }

  Future<void> send() async {
    if (busy || topic.text.trim().isEmpty) return;
    setState(() => busy = true);
    try {
      final r = await commerceRequest('live/event-requests', body: {
        'recipient_id': widget.recipient,
        'topic': topic.text.trim(),
        'note': note.text.trim()
      });
      if (r['status'] != true)
        throw StateError(r['message'] ?? 'Could not send this request.');
      if (mounted) {
        Navigator.pop(context);
        ScaffoldMessenger.of(context).showSnackBar(const SnackBar(
            content: Text('Live request sent in your conversation.')));
      }
    } catch (e) {
      if (mounted) setState(() => error = '$e'.replaceFirst('Bad state: ', ''));
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  @override
  Widget build(BuildContext context) => SafeArea(
      child: Padding(
          padding: EdgeInsets.fromLTRB(
              24, 0, 24, 24 + MediaQuery.viewInsetsOf(context).bottom),
          child: SingleChildScrollView(
              child: Column(
                  mainAxisSize: MainAxisSize.min,
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                Text('Ask ${widget.name} to go live',
                    style: const TextStyle(
                        fontSize: 24, fontWeight: FontWeight.w800)),
                const SizedBox(height: 12),
                const Text('A topic you’d love. A date they choose.',
                    style: TextStyle(color: Colors.white60)),
                const SizedBox(height: 20),
                TextField(
                    controller: topic,
                    maxLength: 120,
                    textCapitalization: TextCapitalization.sentences,
                    decoration: const InputDecoration(
                        labelText: 'What would you like to see?',
                        border: OutlineInputBorder())),
                const SizedBox(height: 12),
                TextField(
                    controller: note,
                    maxLength: 240,
                    maxLines: 2,
                    decoration: const InputDecoration(
                        labelText: 'A note · optional',
                        border: OutlineInputBorder())),
                const Text('Free to request. The host can accept or decline.',
                    style: TextStyle(fontSize: 12, color: Colors.white60)),
                if (error != null)
                  Text(error!,
                      style: const TextStyle(color: Colors.pinkAccent)),
                const SizedBox(height: 18),
                FilledButton.icon(
                    onPressed: busy ? null : send,
                    style: FilledButton.styleFrom(
                        minimumSize: const Size.fromHeight(54)),
                    icon: const Icon(Icons.sensors_rounded),
                    label: Text(busy ? 'Sending…' : 'Request a live')),
              ]))));
}

class _LiveRequestDetails extends StatefulWidget {
  final String id;
  const _LiveRequestDetails({required this.id});
  @override
  State<_LiveRequestDetails> createState() => _LiveRequestDetailsState();
}

class _LiveRequestDetailsState extends State<_LiveRequestDetails> {
  Map<String, dynamic>? data;
  bool canHost = false, busy = false, loading = false;
  String? error;
  Timer? timer;
  @override
  void initState() {
    super.initState();
    load();
    timer = Timer.periodic(const Duration(seconds: 5), (_) => load());
  }

  @override
  void dispose() {
    timer?.cancel();
    super.dispose();
  }

  Future<void> load() async {
    if (loading) return;
    loading = true;
    try {
      final r = await commerceRequest('live/event-requests/${widget.id}');
      if (r['status'] != true)
        throw StateError(r['message'] ?? 'Request unavailable');
      if (mounted)
        setState(() {
          data = Map<String, dynamic>.from(r['data']);
          canHost = r['can_host'] == true;
          error = null;
        });
    } catch (_) {
      if (mounted) setState(() => error = 'Could not update this request.');
    } finally {
      loading = false;
    }
  }

  Future<void> change(String status) async {
    if (busy) return;
    setState(() => busy = true);
    try {
      final r = await commerceRequest('live/event-requests/state',
          body: {'id': widget.id, 'status': status});
      if (r['status'] != true)
        throw StateError(r['message'] ?? 'Request unavailable');
      await load();
    } catch (e) {
      if (mounted) setState(() => error = '$e'.replaceFirst('Bad state: ', ''));
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final d = data;
    final host =
        d != null && d['recipient_id'] == SessionManager.instance.getUserID();
    return SafeArea(
        child: Padding(
            padding: const EdgeInsets.fromLTRB(24, 0, 24, 24),
            child: SingleChildScrollView(
                child: Column(
                    mainAxisSize: MainAxisSize.min,
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                  Row(children: [
                    const Expanded(
                        child: Text('A live, by request',
                            style: TextStyle(
                                fontSize: 24, fontWeight: FontWeight.w800))),
                    IconButton(
                        tooltip: 'Close request',
                        onPressed: () => Navigator.pop(context),
                        icon: const Icon(Icons.close))
                  ]),
                  if (d == null && error == null)
                    const LinearProgressIndicator(),
                  if (error != null)
                    TextButton(onPressed: load, child: Text(error!)),
                  if (d != null) ...[
                    const SizedBox(height: 16),
                    Text('${d['topic']}',
                        style: const TextStyle(
                            fontSize: 21, fontWeight: FontWeight.w700)),
                    if ('${d['note'] ?? ''}'.isNotEmpty)
                      Padding(
                          padding: const EdgeInsets.only(top: 10),
                          child: Text('${d['note']}')),
                    Padding(
                        padding: const EdgeInsets.symmetric(vertical: 16),
                        child: Text(
                            switch (d['status']) {
                              'accepted' => 'Accepted · a date is coming',
                              'declined' => 'Declined',
                              'scheduled' =>
                                'Scheduled · appears after event review',
                              _ => 'Waiting for a reply'
                            },
                            style: const TextStyle(color: Color(0xFFF6D58C)))),
                    if (host && d['status'] == 'pending')
                      Wrap(spacing: 12, children: [
                        FilledButton(
                            onPressed: busy ? null : () => change('accepted'),
                            child: const Text('Accept')),
                        TextButton(
                            onPressed: busy ? null : () => change('declined'),
                            child: const Text('Decline'))
                      ]),
                    if (host && d['status'] == 'accepted')
                      FilledButton.icon(
                          onPressed: () {
                            Navigator.pop(context);
                            Get.to(() => canHost
                                ? ProviderEventForm(
                                    initialCategory: 'live',
                                    initialTitle: '${d['topic']}',
                                    initialNote: '${d['note'] ?? ''}',
                                    liveRequestId: '${d['id']}')
                                : const EarningsWithdrawalScreen());
                          },
                          icon: Icon(canHost ? Icons.event : Icons.sensors),
                          label: Text(
                              canHost ? 'Set a date' : 'Set up live hosting')),
                    if (d['status'] == 'scheduled')
                      FilledButton.icon(
                          onPressed: () {
                            Navigator.pop(context);
                            Get.to(() => const EventsHubScreen(initialTab: 2));
                          },
                          icon: const Icon(Icons.event_outlined),
                          label: const Text('Upcoming events')),
                  ],
                ]))));
  }
}
