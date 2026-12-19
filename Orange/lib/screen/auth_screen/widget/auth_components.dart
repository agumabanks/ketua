import 'package:flutter/material.dart';
import 'package:ketua_ui/utils/color_res.dart';
import 'package:ketua_ui/utils/font_res.dart';

class AuthPrimaryButton extends StatelessWidget {
  final String label;
  final VoidCallback? onPressed;
  final bool busy;
  const AuthPrimaryButton(
      {super.key,
      required this.label,
      required this.onPressed,
      this.busy = false});
  @override
  Widget build(BuildContext context) => Container(
        decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(18),
            gradient: LinearGradient(
                colors: onPressed == null && !busy
                    ? [ColorRes.borderDark, ColorRes.borderDark]
                    : [ColorRes.ketuaAccent, const Color(0xFFE64259)]),
            boxShadow: [
              if (onPressed != null)
                BoxShadow(
                    color: ColorRes.ketuaAccent.withValues(alpha: .16),
                    blurRadius: 20,
                    offset: const Offset(0, 6))
            ]),
        child: Material(
          color: Colors.transparent,
          child: InkWell(
              borderRadius: BorderRadius.circular(18),
              onTap: busy ? null : onPressed,
              child: ConstrainedBox(
                  constraints: const BoxConstraints(minHeight: 56),
                  child: Padding(
                      padding: const EdgeInsets.symmetric(
                          horizontal: 18, vertical: 16),
                      child: Row(
                          mainAxisAlignment: MainAxisAlignment.center,
                          children: [
                            if (busy)
                              const SizedBox(
                                  width: 20,
                                  height: 20,
                                  child: CircularProgressIndicator(
                                      strokeWidth: 2, color: Colors.white))
                            else
                              Flexible(
                                  child: Text(label,
                                      textAlign: TextAlign.center,
                                      style: const TextStyle(
                                          color: Colors.white,
                                          fontSize: 16,
                                          fontFamily: FontRes.semiBold,
                                          fontWeight: FontWeight.w700))),
                            if (!busy) ...[
                              const SizedBox(width: 12),
                              const Icon(Icons.arrow_forward_rounded,
                                  size: 20, color: Colors.white)
                            ],
                          ])))),
        ),
      );
}

class AuthNotice extends StatelessWidget {
  final String message;
  final bool success;
  const AuthNotice({super.key, required this.message, this.success = false});
  @override
  Widget build(BuildContext context) => Semantics(
      liveRegion: true,
      child: Container(
        padding: const EdgeInsets.all(14),
        decoration: BoxDecoration(
            color: (success ? const Color(0xFF5AC69C) : ColorRes.ketuaAccent)
                .withValues(alpha: .09),
            borderRadius: BorderRadius.circular(14),
            border: Border.all(
                color:
                    (success ? const Color(0xFF5AC69C) : ColorRes.ketuaAccent)
                        .withValues(alpha: .25))),
        child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Icon(
              success ? Icons.check_circle_outline : Icons.info_outline_rounded,
              size: 19,
              color:
                  success ? const Color(0xFF80D9B4) : const Color(0xFFFF9EB3)),
          const SizedBox(width: 10),
          Expanded(
              child: Text(message,
                  style: const TextStyle(
                      color: ColorRes.textPrimaryDark,
                      height: 1.45,
                      fontSize: 13)))
        ]),
      ));
}

class AuthCanvas extends StatelessWidget {
  final Widget child;
  const AuthCanvas({super.key, required this.child});
  @override
  Widget build(BuildContext context) => DecoratedBox(
      decoration: const BoxDecoration(
          gradient: RadialGradient(
              center: Alignment.topRight,
              radius: 1.3,
              colors: [Color(0xFF291924), ColorRes.bgDark],
              stops: [0, .72])),
      child: child);
}
