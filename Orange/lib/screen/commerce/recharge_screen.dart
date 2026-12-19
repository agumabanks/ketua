import 'package:ketua_ui/common/button/app_back_button.dart';
import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:ketua_ui/screen/subscription_sheet/plans_view.dart';
import 'account_wallet_screen.dart';

class RechargeScreen extends StatelessWidget {
  final bool liveLimit;
  final bool liveAccess;
  const RechargeScreen(
      {super.key, this.liveLimit = false, this.liveAccess = false});
  @override
  Widget build(BuildContext context) {
    if (!liveLimit && !liveAccess)
      return const AccountWalletScreen(initialTopup: true);
    return Scaffold(
        appBar: AppBar(
            leading: const AppBackButton(),
            title: const Text('Live membership')),
        body: ListView(padding: const EdgeInsets.all(24), children: [
          Text(liveLimit ? 'Daily free entries used' : 'More free live entries',
              style:
                  const TextStyle(fontSize: 26, fontWeight: FontWeight.w700)),
          const SizedBox(height: 12),
          const Text('View Gold and Pro benefits for live access.'),
          const SizedBox(height: 24),
          FilledButton(
              onPressed: () async {
                await Get.to(() => const PlansView());
                if (context.mounted) Navigator.pop(context);
              },
              child: const Text('View membership plans')),
          const SizedBox(height: 16),
          const Text('Paid events require their own ticket.'),
          TextButton.icon(
              onPressed: () => Get.to(() => const AccountWalletScreen()),
              icon: const Icon(Icons.account_balance_wallet_outlined),
              label: const Text('Open Wallet')),
        ]));
  }
}
