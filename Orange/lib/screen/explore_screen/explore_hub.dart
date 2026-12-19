import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:ketua_ui/common/ketua_surfaces.dart';
import 'package:ketua_ui/screen/commerce/account_wallet_screen.dart';
import 'package:ketua_ui/screen/commerce/paid_content_screen.dart';
import 'package:ketua_ui/screen/profile_screen/earnings_withdrawal_screen.dart';
import 'package:ketua_ui/screen/find_match_profile/find_match_profile.dart';
import 'package:ketua_ui/screen/short_video_screen/short_video_screen.dart';
import 'package:ketua_ui/service/session_manager.dart';
import 'events_hub_screen.dart';
import 'experiences_screen.dart';
import 'places_screen.dart';

class ExploreHub extends StatelessWidget {
  const ExploreHub({super.key});
  Widget _tile(String title, String detail, IconData icon, Color color,
          VoidCallback tap) =>
      Material(
          color: const Color(0xFF17171E),
          borderRadius: BorderRadius.circular(23),
          child: InkWell(
              onTap: tap,
              borderRadius: BorderRadius.circular(23),
              child: Padding(
                  padding: const EdgeInsets.all(17),
                  child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(children: [
                          Container(
                              padding: const EdgeInsets.all(10),
                              decoration: BoxDecoration(
                                  color: color.withValues(alpha: .10),
                                  borderRadius: BorderRadius.circular(14)),
                              child: Icon(icon, color: color, size: 23)),
                          const Spacer(),
                          const Icon(Icons.north_east_rounded,
                              size: 16, color: Colors.white38)
                        ]),
                        const SizedBox(height: 18),
                        Text(title,
                            style: const TextStyle(
                                fontSize: 17, fontWeight: FontWeight.w700)),
                        const SizedBox(height: 5),
                        Text(detail,
                            style: const TextStyle(
                                fontSize: 11, color: Colors.white54)),
                      ]))));
  @override
  Widget build(BuildContext context) {
    final goals = SessionManager.instance
            .getSettings()
            ?.relationshipGoals
            ?.where((g) => g.isDeleted != 1)
            .toList() ??
        [];
    return ListView(
        key: const PageStorageKey('explore_hub'),
        padding: const EdgeInsets.fromLTRB(20, 8, 20, 24),
        children: [
          PageHeading(
              title: 'Explore',
              eyebrow: 'Make a moment',
              trailing: IconButton(
                  tooltip: 'Your account',
                  onPressed: () => Get.to(() => const AccountWalletScreen()),
                  icon: const Icon(Icons.account_balance_wallet_outlined,
                      color: warmGold))),
          Material(
              color: Colors.transparent,
              borderRadius: BorderRadius.circular(28),
              clipBehavior: Clip.antiAlias,
              child: InkWell(
                  onTap: () => Get.to(() => const EventsHubScreen()),
                  child: Container(
                      padding: const EdgeInsets.all(22),
                      decoration: const BoxDecoration(
                          gradient: LinearGradient(
                              begin: Alignment.topLeft,
                              end: Alignment.bottomRight,
                              colors: [
                            Color(0xFF442640),
                            Color(0xFF25213C),
                            Color(0xFF1C2B37)
                          ])),
                      child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            const Row(children: [
                              Expanded(
                                  child: Align(
                                      alignment: Alignment.centerLeft,
                                      child: StatusPill('LIVE EXPERIENCES',
                                          color: Color(0xFFFFA2BE),
                                          icon: Icons.sensors_rounded))),
                              SizedBox(width: 12),
                              Icon(Icons.arrow_outward_rounded,
                                  color: Colors.white70, size: 22)
                            ]),
                            const SizedBox(height: 28),
                            const Text('Events & tickets',
                                style: TextStyle(
                                    fontSize: 29,
                                    fontWeight: FontWeight.w800,
                                    letterSpacing: -.8)),
                            const SizedBox(height: 8),
                            const Text('Go live. Get close. Be there.',
                                style: TextStyle(
                                    color: Colors.white60, fontSize: 13)),
                            const SizedBox(height: 24),
                            Wrap(
                                spacing: 12,
                                runSpacing: 10,
                                crossAxisAlignment: WrapCrossAlignment.center,
                                children: [
                                  FilledButton.icon(
                                      onPressed: () =>
                                          Get.to(() => const EventsHubScreen()),
                                      style: FilledButton.styleFrom(
                                          backgroundColor: Colors.white,
                                          foregroundColor:
                                              const Color(0xFF221A29)),
                                      icon: const Icon(Icons.play_arrow_rounded,
                                          size: 18),
                                      label: const Text('Watch live')),
                                  const Text('Free & ticketed entry',
                                      style: TextStyle(
                                          fontSize: 11, color: Colors.white60)),
                                ]),
                          ])))),
          const SizedBox(height: 10),
          Row(children: [
            Expanded(
                child: OutlinedButton.icon(
                    onPressed: () =>
                        Get.to(() => const EventsHubScreen(initialTab: 1)),
                    icon: const Icon(Icons.diamond_outlined,
                        size: 17, color: warmGold),
                    label: const Text('VIP rooms'))),
            const SizedBox(width: 10),
            Expanded(
                child: OutlinedButton.icon(
                    onPressed: () =>
                        Get.to(() => const EventsHubScreen(initialTab: 3)),
                    icon: const Icon(Icons.confirmation_number_outlined,
                        size: 17),
                    label: const Text('My tickets'))),
          ]),
          const SectionHeading('Go somewhere'),
          LayoutBuilder(
              builder: (context, box) => GridView.count(
                      shrinkWrap: true,
                      physics: const NeverScrollableScrollPhysics(),
                      crossAxisCount: box.maxWidth < 250 ||
                              MediaQuery.textScalerOf(context).scale(1) > 1.3
                          ? 1
                          : 2,
                      mainAxisExtent: 174,
                      crossAxisSpacing: 12,
                      mainAxisSpacing: 12,
                      children: [
                        _tile(
                            'AirStay',
                            'Find your next stay',
                            Icons.bed_outlined,
                            const Color(0xFF9FC5E8),
                            () => Get.to(
                                () => const PlacesScreen(category: 'stay'))),
                        _tile(
                            'Date venues',
                            'Set the scene',
                            Icons.restaurant_outlined,
                            const Color(0xFFFFA6B9),
                            () => Get.to(
                                () => const PlacesScreen(category: 'date'))),
                        _tile(
                            'Spa & massage',
                            'Take a moment',
                            Icons.spa_outlined,
                            const Color(0xFFA8CDB8),
                            () => Get.to(
                                () => const PlacesScreen(category: 'spa'))),
                        _tile(
                            'Party tonight',
                            'Find your night',
                            Icons.nightlife_outlined,
                            warmGold,
                            () => Get.to(() => const ExperiencesScreen(
                                category: 'party', tonight: true))),
                      ])),
          if (goals.isNotEmpty) ...[
            const SectionHeading('Find your people'),
            SizedBox(
                height: 113,
                child: ListView.separated(
                    scrollDirection: Axis.horizontal,
                    itemCount: goals.length,
                    separatorBuilder: (_, __) => const SizedBox(width: 10),
                    itemBuilder: (_, i) => SizedBox(
                        width: 170,
                        child: Material(
                            color: const Color(0xFF1C1B25),
                            borderRadius: BorderRadius.circular(22),
                            child: InkWell(
                                borderRadius: BorderRadius.circular(22),
                                onTap: () => Get.to(() => Scaffold(
                                    body: SafeArea(
                                        child: FindMatchProfile(
                                            initialGoal: goals[i])))),
                                child: Padding(
                                    padding: const EdgeInsets.all(16),
                                    child: Column(
                                        crossAxisAlignment:
                                            CrossAxisAlignment.start,
                                        children: [
                                          Icon(
                                              [
                                                Icons.favorite_outline_rounded,
                                                Icons.auto_awesome_outlined,
                                                Icons.people_outline_rounded,
                                                Icons.local_florist_outlined
                                              ][i % 4],
                                              color: warmGold,
                                              size: 22),
                                          const Spacer(),
                                          Text(goals[i].title ?? 'Connect',
                                              maxLines: 2,
                                              overflow: TextOverflow.ellipsis,
                                              style: const TextStyle(
                                                  fontWeight: FontWeight.w700,
                                                  fontSize: 14))
                                        ]))))))),
          ],
          const SectionHeading('A little closer'),
          SurfaceCard(
              padding: EdgeInsets.zero,
              child: Column(children: [
                ListTile(
                    leading:
                        const Icon(Icons.lock_outline_rounded, color: warmGold),
                    title: const Text('Creator exclusives'),
                    trailing: const Icon(Icons.arrow_forward_rounded, size: 18),
                    onTap: () => Get.to(() => const PaidContentScreen())),
                const Divider(
                    height: 1,
                    indent: 56,
                    endIndent: 18,
                    color: Colors.white10),
                ListTile(
                    leading: const Icon(Icons.play_circle_outline_rounded,
                        color: Color(0xFFA9B8FF)),
                    title: const Text('Short videos'),
                    trailing: const Icon(Icons.arrow_forward_rounded, size: 18),
                    onTap: () => Get.to(() => const ShortVideoScreen())),
                const Divider(
                    height: 1,
                    indent: 56,
                    endIndent: 18,
                    color: Colors.white10),
                ListTile(
                    leading: const Icon(Icons.event_available_outlined,
                        color: Color(0xFFA8CDB8)),
                    title: const Text('My reservations'),
                    trailing: const Icon(Icons.arrow_forward_rounded, size: 18),
                    onTap: () => Get.to(() => const ReservationsScreen())),
              ])),
          const SizedBox(height: 18),
          ListTile(
              contentPadding: const EdgeInsets.symmetric(horizontal: 8),
              leading: const Icon(Icons.trending_up_rounded, color: warmGold),
              title: const Text('Earn with KETUA',
                  style: TextStyle(fontWeight: FontWeight.w700)),
              subtitle: const Text('Create. Host. Get rewarded.',
                  style: TextStyle(fontSize: 12)),
              trailing: const Icon(Icons.arrow_forward_rounded, size: 18),
              onTap: () => Get.to(() => const EarningsWithdrawalScreen())),
        ]);
  }
}
