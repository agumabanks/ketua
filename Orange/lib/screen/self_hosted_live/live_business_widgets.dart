import 'dart:math' as math;
import 'package:flutter/material.dart';
import 'package:ketua_ui/model/setting_model.dart';
import 'live_gift_sheet.dart';

class QuickGiftShelf extends StatelessWidget {
  final List<Gifts> gifts;
  final int wallet;
  final bool enabled;
  final void Function(Gifts) onGift;
  final VoidCallback addCoins;
  const QuickGiftShelf(
      {super.key,
      required this.gifts,
      required this.wallet,
      required this.enabled,
      required this.onGift,
      required this.addCoins});
  @override
  Widget build(BuildContext context) {
    final options = gifts.where((g) => !g.isTip).toList();
    final featured = <Gifts>[];
    for (final name in ['rose', 'heartbeat', 'crown']) {
      final item = options
          .where((g) => (g.name ?? '').toLowerCase().contains(name))
          .firstOrNull;
      if (item != null) featured.add(item);
    }
    for (final item in options) {
      if (featured.length >= 3) break;
      if (!featured.contains(item)) featured.add(item);
    }
    return Padding(
        padding: const EdgeInsets.symmetric(horizontal: 16),
        child: Column(children: [
          Row(children: [
            const Icon(Icons.toll_rounded, size: 14, color: Color(0xFFF6D58C)),
            const SizedBox(width: 5),
            Expanded(
                child: Text('$wallet coins',
                    style: const TextStyle(
                        fontSize: 11, color: Color(0xFFF6D58C)))),
            TextButton(
                onPressed: enabled ? addCoins : null,
                style:
                    TextButton.styleFrom(visualDensity: VisualDensity.compact),
                child: const Text('Add coins', style: TextStyle(fontSize: 12)))
          ]),
          Row(children: [
            for (final g in featured)
              Expanded(
                  child: Padding(
                      padding: const EdgeInsets.only(right: 6),
                      child: Material(
                          color: const Color(0xCE292133),
                          borderRadius: BorderRadius.circular(18),
                          child: InkWell(
                              onTap: enabled ? () => onGift(g) : null,
                              borderRadius: BorderRadius.circular(18),
                              child: Padding(
                                  padding: const EdgeInsets.symmetric(
                                      horizontal: 8, vertical: 9),
                                  child: Row(
                                      mainAxisAlignment:
                                          MainAxisAlignment.center,
                                      children: [
                                        Text(giftSymbol(g.name ?? ''),
                                            style:
                                                const TextStyle(fontSize: 25)),
                                        const SizedBox(width: 7),
                                        Flexible(
                                            child: Column(
                                                crossAxisAlignment:
                                                    CrossAxisAlignment.start,
                                                children: [
                                              Text(g.name ?? 'Gift',
                                                  maxLines: 1,
                                                  overflow:
                                                      TextOverflow.ellipsis,
                                                  style: const TextStyle(
                                                      fontSize: 11,
                                                      fontWeight:
                                                          FontWeight.w700)),
                                              Text('${g.coinPrice} coins',
                                                  maxLines: 1,
                                                  style: const TextStyle(
                                                      fontSize: 10,
                                                      color: Color(0xFFF6D58C)))
                                            ]))
                                      ]))))))
          ]),
        ]));
  }
}

class LiveStatusLabel extends StatelessWidget {
  final bool online, host, showCount;
  final int viewers;
  final String fallback;
  const LiveStatusLabel(
      {super.key,
      required this.online,
      required this.host,
      required this.showCount,
      required this.viewers,
      required this.fallback});
  @override
  Widget build(BuildContext context) =>
      Row(mainAxisSize: MainAxisSize.min, children: [
        Container(
            width: 7,
            height: 7,
            decoration: BoxDecoration(
                shape: BoxShape.circle,
                color: online
                    ? (host ? const Color(0xFFFF4D78) : const Color(0xFF72F4C1))
                    : Colors.white38,
                boxShadow: online
                    ? [
                        BoxShadow(
                            color:
                                (host ? Colors.pinkAccent : Colors.greenAccent)
                                    .withValues(alpha: .5),
                            blurRadius: 8)
                      ]
                    : null)),
        const SizedBox(width: 6),
        Flexible(
            child: Text(
                online
                    ? '${host ? 'LIVE' : 'Connected'}${showCount ? ' · $viewers watching' : ''}'
                    : fallback,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: TextStyle(
                    color: online ? const Color(0xFFFFC4D9) : Colors.white60,
                    fontSize: 11,
                    fontWeight: FontWeight.w700))),
      ]);
}

class GiftCelebration extends StatelessWidget {
  final Map<String, dynamic> event;
  const GiftCelebration({super.key, required this.event});
  @override
  Widget build(BuildContext context) {
    final reduced = MediaQuery.disableAnimationsOf(context);
    final gift = event['gift'] as Map? ?? {};
    final content = Container(
        constraints: const BoxConstraints(maxWidth: 280),
        padding: const EdgeInsets.symmetric(horizontal: 24, vertical: 20),
        decoration: BoxDecoration(
            gradient: const LinearGradient(
                begin: Alignment.topLeft,
                end: Alignment.bottomRight,
                colors: [Color(0xF7623156), Color(0xE9252344)]),
            borderRadius: BorderRadius.circular(30),
            border: Border.all(color: const Color(0xBBF6D58C), width: 1.3),
            boxShadow: const [
              BoxShadow(
                  color: Color(0x557E4C98), blurRadius: 40, spreadRadius: 8)
            ]),
        child: Column(mainAxisSize: MainAxisSize.min, children: [
          Text(giftSymbol('${gift['gift_name']}'),
              style: const TextStyle(fontSize: 70)),
          const SizedBox(height: 8),
          Text('${gift['gift_name']} ×${gift['quantity'] ?? 1}',
              textAlign: TextAlign.center,
              style:
                  const TextStyle(fontSize: 22, fontWeight: FontWeight.w800)),
          const SizedBox(height: 5),
          Text('${event['name']} sent ${gift['coins']} coins',
              textAlign: TextAlign.center,
              maxLines: 2,
              overflow: TextOverflow.ellipsis,
              style: const TextStyle(color: Color(0xFFF6D58C), fontSize: 12)),
        ]));
    if (reduced) return content;
    return TweenAnimationBuilder<double>(
        key: ValueKey(event['id']),
        tween: Tween(begin: 0, end: 1),
        duration: const Duration(seconds: 8),
        builder: (c, t, child) {
          final entry = Curves.easeOutBack.transform((t / .12).clamp(0, 1));
          final opacity = t < .08
              ? (t / .08)
              : t > .82
                  ? (1 - t) / .18
                  : 1.0;
          return Opacity(
              opacity: opacity.clamp(0, 1),
              child: CustomPaint(
                  painter: _GiftParticles(t),
                  child: Transform.translate(
                      offset: Offset(0, math.sin(t * math.pi * 4) * 4),
                      child: Transform.scale(
                          scale: .65 + .35 * entry, child: child))));
        },
        child: content);
  }
}

class _GiftParticles extends CustomPainter {
  final double t;
  _GiftParticles(this.t);
  @override
  void paint(Canvas canvas, Size size) {
    final center = Offset(size.width / 2, size.height / 2);
    for (var i = 0; i < 18; i++) {
      final phase = (t * 1.7 + i / 18) % 1;
      final angle = i * 2.399963;
      final radius = 55 + phase * 150;
      final p = center +
          Offset(math.cos(angle) * radius, math.sin(angle) * radius * .8);
      final paint = Paint()
        ..color = (i.isEven ? const Color(0xFFFFC4D9) : const Color(0xFFF6D58C))
            .withValues(alpha: (math.sin(phase * math.pi) * .85).clamp(0, 1));
      final r = 2.5 + (i % 4);
      canvas.drawCircle(p, r, paint);
      if (i % 3 == 0) {
        canvas.drawLine(p - Offset(r * 2, 0), p + Offset(r * 2, 0),
            paint..strokeWidth = 1.3);
        canvas.drawLine(p - Offset(0, r * 2), p + Offset(0, r * 2), paint);
      }
    }
  }

  @override
  bool shouldRepaint(_GiftParticles old) => old.t != t;
}

class LiveCommentsOverlay extends StatelessWidget {
  final List<Map<String, dynamic>> comments;
  final void Function(Map<String, dynamic>)? moderate;
  const LiveCommentsOverlay({super.key, required this.comments, this.moderate});
  @override
  Widget build(BuildContext context) {
    final visible = comments.reversed.take(5).toList().reversed.toList();
    return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      for (var i = 0; i < visible.length; i++)
        AnimatedOpacity(
            key: ValueKey(visible[i]['id']),
            duration: MediaQuery.disableAnimationsOf(context)
                ? Duration.zero
                : const Duration(milliseconds: 280),
            opacity: (visible.length == 5 && i < 2) ? (0.4 + i * 0.2) : 1.0,
            child: Padding(
                padding: const EdgeInsets.only(top: 5),
                child: GestureDetector(
                    onLongPress:
                        moderate == null ? null : () => moderate!(visible[i]),
                    child: Container(
                        padding: const EdgeInsets.symmetric(
                            horizontal: 12, vertical: 7),
                        decoration: BoxDecoration(
                            color: const Color(0xA2121018),
                            borderRadius: BorderRadius.circular(14)),
                        child: Text.rich(
                            TextSpan(children: [
                              TextSpan(
                                  text: '${visible[i]['name']}  ',
                                  style: const TextStyle(
                                      fontWeight: FontWeight.w800,
                                      color: Color(0xFFFFBED6))),
                              TextSpan(text: '${visible[i]['body']}')
                            ]),
                            maxLines: 2,
                            overflow: TextOverflow.ellipsis,
                            style: const TextStyle(fontSize: 12))))))
    ]);
  }
}
