import 'package:flutter/material.dart';

/// The arrow stays compact; the entire 56-pixel leading area responds to taps.
class AppBackButton extends StatelessWidget {
  final VoidCallback? onPressed;
  final Color? color;
  const AppBackButton({super.key, this.onPressed, this.color});
  @override
  Widget build(BuildContext context) => SizedBox.square(
      dimension: 56,
      child: BackButton(
          onPressed: onPressed,
          color: color,
          style: const ButtonStyle(
              minimumSize: WidgetStatePropertyAll(Size(56, 56)),
              padding: WidgetStatePropertyAll(EdgeInsets.all(16)),
              tapTargetSize: MaterialTapTargetSize.padded)));
}
