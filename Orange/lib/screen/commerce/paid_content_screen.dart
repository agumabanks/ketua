import 'package:ketua_ui/common/button/app_back_button.dart';
import 'package:ketua_ui/service/session_manager.dart';

import 'paid_media_viewer.dart';

import 'package:intl/intl.dart';
import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:ketua_ui/service/private_media_store.dart';
import 'package:ketua_ui/api_provider/api_provider.dart';
import 'package:ketua_ui/utils/const_res.dart';
import 'package:ketua_ui/utils/color_res.dart';

import 'commerce_api.dart';

class PaidContentScreen extends StatefulWidget {
  const PaidContentScreen({super.key});
  @override
  State<PaidContentScreen> createState() => _ContentState();
}

class _ContentState extends State<PaidContentScreen> {
  List<Map<String, dynamic>>? items;
  String? error;
  bool busy = false;
  final Map<int, String> keys = {};
  @override
  void initState() {
    super.initState();
    load();
  }

  Future<void> load() async {
    try {
      final r = await commerceRequest('premium/content');
      if (r['status'] != true) throw StateError('Unavailable');
      if (mounted)
        setState(() {
          items = List<Map<String, dynamic>>.from(r['data'] ?? []);
          error = null;
        });
    } catch (_) {
      if (mounted) setState(() => error = 'Unable to load content.');
    }
  }

  Future<void> open(Map<String, dynamic> p) async {
    if (busy) return;
    final ownerId = SessionManager.instance.getUserID();
    setState(() => busy = true);
    try {
      if (p['unlocked'] != true) {
        final ok = await confirmAccountPurchase(
          context,
          title: 'Unlock · ${p['title']}',
          kind: 'content',
          itemId: '${p['id']}',
          currency: p['currency_code'],
          amount: p['amount_minor'],
          idempotencyKey: keys.putIfAbsent(p['id'], purchaseKey),
        );
        if (!ok) return;
        keys.remove(p['id']);
        await load();
      }
      if (!mounted ||
          ownerId != SessionManager.instance.getUserID() ||
          !SessionManager.instance.isAuthenticated)
        return;
      final access = await commerceRequest('premium/content/${p['id']}/access');
      if (access['status'] != true || access['access_mark'] is! String)
        throw StateError('Access unavailable');
      final file = await PrivateMediaStore.download(
        Uri.parse('${ConstRes.aBaseUrl}premium/content/${p['id']}/media'),
        ApiProvider().authHeaders(),
      );
      try {
        if (!mounted ||
            ownerId != SessionManager.instance.getUserID() ||
            !SessionManager.instance.isAuthenticated)
          return;
        await Get.to(
          () => PaidMediaViewer(
            file: file,
            contentId: (p['id'] as num).toInt(),
            ownerId: ownerId,
            title: '${p['title']}',
            mime: '${p['mime']}',
            accessMark: access['access_mark'],
          ),
        );
      } finally {
        if (await file.exists()) await file.delete();
      }
    } catch (_) {
      if (mounted)
        setState(
          () =>
              error = 'Content could not be opened. Your purchase is retained.',
        );
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    backgroundColor: ColorRes.bgDark,
    appBar: AppBar(
      leading: const AppBackButton(),
      title: const Text('Creator exclusives'),
    ),
    body: RefreshIndicator(
      onRefresh: load,
      child: ListView(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: EdgeInsets.fromLTRB(
          20,
          16,
          20,
          24 + MediaQuery.paddingOf(context).bottom,
        ),
        children: [
          const Text(
            'A closer look at their world.',
            style: TextStyle(
              fontSize: 26,
              height: 1.2,
              fontWeight: FontWeight.w900,
            ),
          ),
          const SizedBox(height: 16),
          if (items == null && error == null)
            const Center(child: CircularProgressIndicator()),
          if (error != null) TextButton(onPressed: load, child: Text(error!)),
          if (items?.isEmpty == true)
            const Text('Creator exclusives will appear here.'),
          for (final p in items ?? [])
            Card(
              margin: const EdgeInsets.only(top: 16),
              child: ListTile(
                contentPadding: const EdgeInsets.all(20),
                leading: Icon(
                  p['unlocked'] == true ? Icons.lock_open : Icons.lock_outline,
                  color: const Color(0xFFE7BC43),
                ),
                title: Text(
                  '${p['title']}',
                  style: const TextStyle(fontWeight: FontWeight.w800),
                ),
                subtitle: Text(
                  '${p['description']}\n${NumberFormat.currency(symbol: '${p['currency_code']} ', decimalDigits: p['currency_code'] == 'USD' ? 2 : 0).format((p['amount_minor'] as num) / (p['currency_code'] == 'USD' ? 100 : 1))} · ${p['unlocked'] == true ? 'Unlocked' : 'One-time access'}',
                ),
                trailing: const Icon(Icons.arrow_forward),
                onTap: busy ? null : () => open(p),
              ),
            ),
        ],
      ),
    ),
  );
}
