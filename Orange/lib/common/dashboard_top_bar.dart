import 'package:flutter/material.dart';
import 'package:ketua_ui/common/ketua_wordmark.dart';

class DashboardTopBar extends StatelessWidget {
  final VoidCallback onNotificationTap;
  final VoidCallback? onTitleTap;
  final VoidCallback onSearchTap;
  final VoidCallback onLivesBtnClick;
  final int? isDating;
  final bool liveAvailable;

  const DashboardTopBar(
      {super.key,
      required this.onNotificationTap,
      this.onTitleTap,
      required this.onSearchTap,
      required this.onLivesBtnClick,
      required this.isDating,
      this.liveAvailable = false});

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 15.0, vertical: 5),
      child: Row(
        children: [
          Expanded(
              child: Align(
                  alignment: Alignment.centerLeft,
                  child: FittedBox(
                      fit: BoxFit.scaleDown,
                      child: InkWell(
                          onTap: onTitleTap,
                          child: const KetuaWordmark(size: 28))))),
          Row(
            spacing: 5,
            children: [
              if (isDating == 1)
                IconButton.filledTonal(
                    tooltip: 'Notifications',
                    onPressed: onNotificationTap,
                    style: IconButton.styleFrom(
                        backgroundColor: Colors.white.withValues(alpha: .05),
                        foregroundColor: Colors.white70),
                    icon:
                        const Icon(Icons.notifications_none_rounded, size: 22)),
              IconButton.filledTonal(
                  tooltip: 'Search',
                  onPressed: onSearchTap,
                  style: IconButton.styleFrom(
                      backgroundColor: Colors.white.withValues(alpha: .05),
                      foregroundColor: Colors.white70),
                  icon: const Icon(Icons.search_rounded, size: 22)),
            ],
          )
        ],
      ),
    );
  }
}
