import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';

class LiveRequestQueue extends StatefulWidget {
  final ValueListenable<List<Map<String, dynamic>>> requests;
  final bool host;
  final Future<bool> Function(int id, String state) onChange;
  const LiveRequestQueue(
      {super.key,
      required this.requests,
      required this.host,
      required this.onChange});
  @override
  State<LiveRequestQueue> createState() => _RequestQueueState();
}

class _RequestQueueState extends State<LiveRequestQueue> {
  final busy = <int>{};
  Future<void> change(Map<String, dynamic> e, String state) async {
    final id = (e['id'] as num).toInt();
    if (busy.contains(id)) return;
    setState(() => busy.add(id));
    try {
      await widget.onChange(id, state);
    } finally {
      if (mounted) setState(() => busy.remove(id));
    }
  }

  @override
  Widget build(BuildContext context) => SafeArea(
          child: ConstrainedBox(
        constraints:
            BoxConstraints(maxHeight: MediaQuery.sizeOf(context).height * .8),
        child: ValueListenableBuilder<List<Map<String, dynamic>>>(
            valueListenable: widget.requests,
            builder: (ctx, requests, _) => ListView(
                    shrinkWrap: true,
                    padding: const EdgeInsets.fromLTRB(20, 0, 20, 24),
                    children: [
                      Row(children: [
                        Expanded(
                            child: Text(
                                widget.host
                                    ? 'Your request queue'
                                    : 'Your requests',
                                style: const TextStyle(
                                    fontSize: 24,
                                    fontWeight: FontWeight.w800))),
                        IconButton(
                            tooltip: 'Close requests',
                            onPressed: () => Navigator.pop(context),
                            icon: const Icon(Icons.close))
                      ]),
                      const Text(
                          'Gifts are already delivered. Requests are optional.',
                          style:
                              TextStyle(color: Colors.white60, fontSize: 12)),
                      const SizedBox(height: 16),
                      if (requests.isEmpty)
                        const Padding(
                            padding: EdgeInsets.all(24),
                            child: Text('Requests will appear here.')),
                      for (final e in requests)
                        Container(
                            margin: const EdgeInsets.only(bottom: 12),
                            padding: const EdgeInsets.all(16),
                            decoration: BoxDecoration(
                                color: Colors.white.withValues(alpha: .06),
                                borderRadius: BorderRadius.circular(20)),
                            child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text(
                                      '${e['name']} · ${e['gift']?['coins'] ?? 0} coins',
                                      style: const TextStyle(
                                          color: Color(0xFFF6D58C),
                                          fontWeight: FontWeight.w700)),
                                  const SizedBox(height: 8),
                                  Text('${e['body'] ?? ''}'),
                                  const SizedBox(height: 8),
                                  Text(
                                      switch (e['request_state']) {
                                        'accepted' => 'Accepted',
                                        'declined' => 'Declined',
                                        'completed' => 'Done',
                                        _ => 'New request'
                                      },
                                      style: const TextStyle(
                                          color: Colors.white60, fontSize: 12)),
                                  if (widget.host &&
                                      e['request_state'] == 'sent')
                                    Wrap(spacing: 12, children: [
                                      FilledButton(
                                          onPressed: busy.contains(e['id'])
                                              ? null
                                              : () => change(e, 'accepted'),
                                          child: const Text('Accept')),
                                      TextButton(
                                          onPressed: busy.contains(e['id'])
                                              ? null
                                              : () => change(e, 'declined'),
                                          child: const Text('Decline'))
                                    ]),
                                  if (widget.host &&
                                      e['request_state'] == 'accepted')
                                    FilledButton(
                                        onPressed: busy.contains(e['id'])
                                            ? null
                                            : () => change(e, 'completed'),
                                        child: const Text('Mark done')),
                                ])),
                    ])),
      ));
}
