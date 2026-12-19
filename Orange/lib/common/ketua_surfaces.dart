import 'package:flutter/material.dart';
import 'package:ketua_ui/common/custom_image.dart';
import 'package:ketua_ui/utils/color_res.dart';

const warmGold = Color(0xFFEAC58B);

class PageHeading extends StatelessWidget {
  final String title, eyebrow;
  final Widget? trailing;
  const PageHeading(
      {super.key, required this.title, required this.eyebrow, this.trailing});
  @override
  Widget build(BuildContext context) => Padding(
      padding: const EdgeInsets.only(top: 8, bottom: 22),
      child: Row(crossAxisAlignment: CrossAxisAlignment.center, children: [
        Expanded(
            child:
                Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text(eyebrow.toUpperCase(),
              style: const TextStyle(
                  color: warmGold,
                  fontSize: 10,
                  fontWeight: FontWeight.w700,
                  letterSpacing: 2.2)),
          const SizedBox(height: 8),
          Text(title,
              style: const TextStyle(
                  fontSize: 32,
                  height: 1.1,
                  fontWeight: FontWeight.w800,
                  letterSpacing: -1.1)),
        ])),
        if (trailing != null) trailing!,
      ]));
}

class SurfaceCard extends StatelessWidget {
  final Widget child;
  final EdgeInsetsGeometry padding;
  final Color? tint;
  const SurfaceCard(
      {super.key,
      required this.child,
      this.padding = const EdgeInsets.all(18),
      this.tint});
  @override
  Widget build(BuildContext context) => Material(
      color: tint ?? const Color(0xFF17171E),
      clipBehavior: Clip.antiAlias,
      shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(24),
          side: BorderSide(color: Colors.white.withValues(alpha: .07))),
      child: Padding(padding: padding, child: child));
}

class StatusPill extends StatelessWidget {
  final String label;
  final Color color;
  final IconData? icon;
  const StatusPill(this.label, {super.key, this.color = warmGold, this.icon});
  @override
  Widget build(BuildContext context) => Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
      decoration: BoxDecoration(
          color: color.withValues(alpha: .10),
          borderRadius: BorderRadius.circular(12)),
      child: Row(mainAxisSize: MainAxisSize.min, children: [
        if (icon != null) ...[
          Icon(icon, size: 13, color: color),
          const SizedBox(width: 5)
        ],
        Flexible(
            child: Text(label,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: TextStyle(
                    color: color, fontSize: 11, fontWeight: FontWeight.w700))),
      ]));
}

class SectionHeading extends StatelessWidget {
  final String title;
  final Widget? action;
  const SectionHeading(this.title, {super.key, this.action});
  @override
  Widget build(BuildContext context) => Padding(
      padding: const EdgeInsets.only(top: 24, bottom: 12),
      child: Row(children: [
        Expanded(
            child: Text(title,
                style: const TextStyle(
                    fontSize: 18,
                    fontWeight: FontWeight.w700,
                    letterSpacing: -.3))),
        if (action != null) action!
      ]));
}

class EmptyPanel extends StatelessWidget {
  final IconData icon;
  final String title, subtitle;
  final Widget? action;
  const EmptyPanel(
      {super.key,
      required this.icon,
      required this.title,
      required this.subtitle,
      this.action});
  @override
  Widget build(BuildContext context) => Padding(
      padding: const EdgeInsets.symmetric(vertical: 32),
      child: Column(children: [
        Container(
            padding: const EdgeInsets.all(22),
            decoration: const BoxDecoration(
                color: Color(0xFF24202D), shape: BoxShape.circle),
            child: Icon(icon, color: warmGold, size: 32)),
        const SizedBox(height: 20),
        Text(title,
            textAlign: TextAlign.center,
            style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w700)),
        const SizedBox(height: 8),
        Text(subtitle,
            textAlign: TextAlign.center,
            style: const TextStyle(
                color: ColorRes.textSecondaryDark, height: 1.5)),
        if (action != null) ...[const SizedBox(height: 18), action!],
      ]));
}

class MemberAvatar extends StatelessWidget {
  final String name;
  final String? image;
  final double size;
  const MemberAvatar(
      {super.key, required this.name, this.image, this.size = 56});
  @override
  Widget build(BuildContext context) => Container(
      width: size,
      height: size,
      clipBehavior: Clip.antiAlias,
      decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(size * .36),
          gradient: const LinearGradient(
              colors: [Color(0xFF493149), Color(0xFF232E43)])),
      child: image != null && image!.isNotEmpty
          ? CustomImage(
              image: image,
              fullname: name,
              width: size,
              height: size,
              radius: size * .36,
              cacheWidth: (size * 3).round())
          : Center(
              child: Text(
                  name.trim().isEmpty
                      ? 'K'
                      : name.trim().characters.first.toUpperCase(),
                  style: TextStyle(
                      fontSize: size * .35,
                      fontWeight: FontWeight.w700,
                      color: warmGold))));
}
