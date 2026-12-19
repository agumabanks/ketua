import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:ketua_ui/utils/color_res.dart';

class KetuaNavigation extends StatelessWidget {
  final List<String> labels;
  final int selected, likes;
  final bool dating;
  final ValueChanged<int> onSelect;
  const KetuaNavigation(
      {super.key,
      required this.labels,
      required this.selected,
      required this.onSelect,
      this.likes = 0,
      this.dating = true});
  @override
  Widget build(BuildContext context) => Container(
      decoration: BoxDecoration(
          color: const Color(0xFF111116),
          borderRadius: const BorderRadius.vertical(top: Radius.circular(26)),
          border: Border(
              top: BorderSide(color: Colors.white.withValues(alpha: .08)))),
      child: SafeArea(
          top: false,
          child: Padding(
              padding: const EdgeInsets.fromLTRB(8, 7, 8, 5),
              child: Row(
                  children: List.generate(labels.length, (i) {
                final active = i == selected;
                final color =
                    active ? const Color(0xFFFF769C) : const Color(0xFF858594);
                final symbol = dating
                    ? i
                    : (labels.length == 3 ? [1, 3, 4][i] : [3, 4][i]);
                return Expanded(
                    child: Semantics(
                        label: dating && i == 2 && likes > 0
                            ? '${labels[i]}, $likes new'
                            : labels[i],
                        excludeSemantics: true,
                        onTap: () {
                          if (i != selected) onSelect(i);
                        },
                        selected: active,
                        button: true,
                        child: InkWell(
                            borderRadius: BorderRadius.circular(18),
                            onTap: () {
                              if (i != selected) {
                                HapticFeedback.selectionClick();
                                onSelect(i);
                              }
                            },
                            child: AnimatedContainer(
                                duration: const Duration(milliseconds: 180),
                                padding:
                                    const EdgeInsets.symmetric(vertical: 8),
                                decoration: BoxDecoration(
                                    color: active
                                        ? ColorRes.ketuaAccent
                                            .withValues(alpha: .07)
                                        : Colors.transparent,
                                    borderRadius: BorderRadius.circular(18)),
                                child: Column(
                                    mainAxisSize: MainAxisSize.min,
                                    children: [
                                      SizedBox(
                                          height: 31,
                                          child: Center(
                                              child: Badge(
                                                  isLabelVisible: dating &&
                                                      i == 2 &&
                                                      likes > 0,
                                                  label: Text(
                                                      likes > 99
                                                          ? '99+'
                                                          : '$likes',
                                                      style: const TextStyle(
                                                          fontSize: 9)),
                                                  child: CustomPaint(
                                                      size: const Size(27, 27),
                                                      painter: _NavMark(symbol,
                                                          color, active))))),
                                      const SizedBox(height: 4),
                                      Text(labels[i],
                                          maxLines: 1,
                                          overflow: TextOverflow.ellipsis,
                                          style: TextStyle(
                                              fontSize: 10,
                                              fontWeight: active
                                                  ? FontWeight.w800
                                                  : FontWeight.w500,
                                              color: color,
                                              letterSpacing: .2)),
                                    ])))));
              })))));
}

class _NavMark extends CustomPainter {
  final int kind;
  final Color color;
  final bool active;
  const _NavMark(this.kind, this.color, this.active);
  @override
  void paint(Canvas canvas, Size size) {
    canvas.save();
    canvas.scale(size.width / 28, size.height / 28);
    final p = Paint()
      ..color = color
      ..style = PaintingStyle.stroke
      ..strokeWidth = 1.8
      ..strokeCap = StrokeCap.round
      ..strokeJoin = StrokeJoin.round;
    switch (kind) {
      case 0:
        canvas.save();
        canvas.translate(3, 3);
        canvas.rotate(-.14);
        canvas.drawRRect(
            RRect.fromRectAndRadius(
                const Rect.fromLTWH(1, 0, 16, 20), const Radius.circular(4)),
            p..color = color.withValues(alpha: .45));
        canvas.restore();
        p.color = color;
        canvas.drawRRect(
            RRect.fromRectAndRadius(
                const Rect.fromLTWH(8, 4, 16, 21), const Radius.circular(4)),
            p);
        canvas.drawPath(
            Path()
              ..moveTo(12, 15)
              ..lineTo(16, 11)
              ..lineTo(20, 15)
              ..lineTo(16, 19)
              ..close(),
            p);
      case 1:
        canvas.drawCircle(
            const Offset(14, 14), 11, p..color = color.withValues(alpha: .5));
        p.color = color;
        canvas.drawPath(
            Path()
              ..moveTo(18.5, 7)
              ..lineTo(17, 17)
              ..lineTo(7, 20.5)
              ..lineTo(10.5, 10.5)
              ..close(),
            p);
        canvas.drawCircle(const Offset(14, 14), 1.6, Paint()..color = color);
      case 2:
        final heart = Path()
          ..moveTo(14, 24)
          ..cubicTo(10, 20, 2, 15, 2, 9)
          ..cubicTo(2, 2, 11, 1, 14, 7)
          ..cubicTo(18, 1, 26, 3, 26, 9)
          ..cubicTo(26, 15, 18, 21, 14, 24)
          ..close();
        if (active)
          canvas.drawPath(heart, Paint()..color = color.withValues(alpha: .16));
        canvas.drawPath(heart, p);
      case 3:
        canvas.drawPath(
            Path()
              ..moveTo(7, 3)
              ..lineTo(22, 3)
              ..quadraticBezierTo(26, 3, 26, 7)
              ..lineTo(26, 17)
              ..quadraticBezierTo(26, 21, 22, 21)
              ..lineTo(12, 21)
              ..lineTo(5, 26)
              ..lineTo(5, 20)
              ..quadraticBezierTo(2, 19, 2, 16)
              ..lineTo(2, 8)
              ..quadraticBezierTo(2, 3, 7, 3),
            p);
        for (final x in [9.0, 14.0, 19.0])
          canvas.drawCircle(Offset(x, 12), 1.1, Paint()..color = color);
      default:
        canvas.drawCircle(const Offset(14, 8), 5, p);
        canvas.drawPath(
            Path()
              ..moveTo(3, 25)
              ..lineTo(3, 23)
              ..cubicTo(3, 13, 25, 13, 25, 23)
              ..lineTo(25, 25),
            p);
    }
    canvas.restore();
  }

  @override
  bool shouldRepaint(covariant _NavMark old) =>
      old.kind != kind || old.color != color || old.active != active;
}
