import 'dart:async';
import 'package:flutter/material.dart';

class EventCountdown extends StatefulWidget {
  final DateTime startsAt;
  final Duration serverOffset;
  final bool vip;
  const EventCountdown(
      {super.key,
      required this.startsAt,
      this.serverOffset = Duration.zero,
      this.vip = false});
  @override
  State<EventCountdown> createState() => _CountdownState();
}

class _CountdownState extends State<EventCountdown> {
  Timer? timer;
  @override
  void initState() {
    super.initState();
    timer = Timer.periodic(const Duration(seconds: 1), (_) {
      if (mounted) setState(() {});
    });
  }

  @override
  void dispose() {
    timer?.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final left =
        widget.startsAt.difference(DateTime.now().add(widget.serverOffset));
    final seconds = left.inSeconds.clamp(0, 315360000);
    final days = seconds ~/ 86400;
    final h = (seconds % 86400) ~/ 3600;
    final m = (seconds % 3600) ~/ 60;
    final s = seconds % 60;
    final label = seconds == 0
        ? 'Starting now'
        : '${days > 0 ? '${days}d ' : ''}${h.toString().padLeft(2, '0')}:${m.toString().padLeft(2, '0')}:${s.toString().padLeft(2, '0')}';
    return Semantics(
        label: '${widget.vip ? 'VIP event' : 'Event'} $label',
        excludeSemantics: true,
        child: Container(
            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
            decoration: BoxDecoration(
                color: const Color(0xFF332A3C),
                borderRadius: BorderRadius.circular(14)),
            child: Row(mainAxisSize: MainAxisSize.min, children: [
              Icon(widget.vip ? Icons.diamond_outlined : Icons.schedule,
                  size: 16, color: const Color(0xFFF6D58C)),
              const SizedBox(width: 8),
              Text(label,
                  style: const TextStyle(
                      fontSize: 14,
                      fontWeight: FontWeight.w800,
                      fontFeatures: [FontFeature.tabularFigures()],
                      color: Color(0xFFF6D58C)))
            ])));
  }
}
