import 'package:ketua_ui/common/button/app_back_button.dart';
import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:ketua_ui/screen/self_hosted_live/live_rooms_screen.dart';
import 'package:ketua_ui/screen/commerce/account_wallet_screen.dart';
import 'experiences_screen.dart';

class EventsHubScreen extends StatelessWidget {
  final int initialTab;
  const EventsHubScreen({super.key, this.initialTab = 0});
  @override
  Widget build(BuildContext context) => DefaultTabController(
      length: 4,
      initialIndex: initialTab,
      child: Scaffold(
          appBar: AppBar(
              leading: const AppBackButton(),
              title: const Text('Events & tickets'),
              actions: [
                IconButton(
                    tooltip: 'Your account',
                    onPressed: () => Get.to(() => const AccountWalletScreen()),
                    icon: const Icon(Icons.account_balance_wallet_outlined))
              ],
              bottom: const EventsHubTabs()),
          body: const _EventPages()));
}

class EventsHubTabs extends StatelessWidget implements PreferredSizeWidget {
  const EventsHubTabs({super.key});
  @override
  Size get preferredSize => const Size.fromHeight(48);
  @override
  Widget build(BuildContext context) {
    final scroll = MediaQuery.textScalerOf(context).scale(12) > 16;
    return TabBar(
        isScrollable: scroll,
        tabAlignment: scroll ? TabAlignment.start : TabAlignment.fill,
        padding: const EdgeInsets.symmetric(horizontal: 4),
        labelPadding: const EdgeInsets.symmetric(horizontal: 6),
        labelStyle: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600),
        unselectedLabelStyle: const TextStyle(fontSize: 12),
        tabs: const [
          Tab(text: 'Live now'),
          Tab(text: 'VIP rooms'),
          Tab(text: 'Upcoming'),
          Tab(text: 'My tickets')
        ]);
  }
}

class _EventPages extends StatelessWidget {
  const _EventPages();
  @override
  Widget build(BuildContext context) {
    final tabs = DefaultTabController.of(context);
    return ListenableBuilder(
        listenable: tabs,
        builder: (_, __) => TabBarView(children: [
              LiveRoomsScreen(embedded: true, active: tabs.index == 0),
              LiveRoomsScreen(
                  embedded: true, vipOnly: true, active: tabs.index == 1),
              ExperiencesScreen(embedded: true, active: tabs.index == 2),
              ExperiencesScreen(
                  ticketsOnly: true, embedded: true, active: tabs.index == 3),
            ]));
  }
}
