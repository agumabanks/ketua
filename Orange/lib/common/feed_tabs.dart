import 'package:flutter/material.dart';
import 'package:ketua_ui/utils/color_res.dart';

class FeedTabs extends StatelessWidget {
  final int selected;
  final ValueChanged<int> onSelect;
  const FeedTabs({super.key, required this.selected, required this.onSelect});

  @override
  Widget build(BuildContext context) => SingleChildScrollView(
        scrollDirection: Axis.horizontal,
        child: Row(mainAxisSize: MainAxisSize.min, children: [
          for (final entry in const ['For you', 'Videos'].asMap().entries)
            Semantics(
              selected: selected == entry.key,
              child: TextButton(
                onPressed: () => onSelect(entry.key),
                style: TextButton.styleFrom(
                  padding: const EdgeInsets.symmetric(horizontal: 10),
                  minimumSize: const Size(0, 48),
                  foregroundColor: selected == entry.key
                      ? ColorRes.textPrimaryDark
                      : ColorRes.textSecondaryDark,
                ),
                child: Column(mainAxisSize: MainAxisSize.min, children: [
                  Text(entry.value,
                      style: TextStyle(
                          fontSize: 20,
                          fontWeight: selected == entry.key
                              ? FontWeight.w700
                              : FontWeight.w500)),
                  const SizedBox(height: 7),
                  AnimatedContainer(
                      duration: const Duration(milliseconds: 160),
                      height: 3,
                      width: 24,
                      decoration: BoxDecoration(
                          color: selected == entry.key
                              ? ColorRes.ketuaAccent
                              : Colors.transparent,
                          borderRadius: BorderRadius.circular(2))),
                ]),
              ),
            ),
        ]),
      );
}
