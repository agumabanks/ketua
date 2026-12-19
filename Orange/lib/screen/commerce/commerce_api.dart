import 'account_wallet_screen.dart';
import 'package:ketua_ui/service/pending_operation_store.dart';
import 'dart:async';
import 'dart:convert';
import 'dart:math';
import 'package:http/http.dart' as http;
import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:ketua_ui/api_provider/api_provider.dart';
import 'package:ketua_ui/utils/const_res.dart';

final premiumAdsHidden = ValueNotifier<bool>(true);
String purchaseKey() {
  final r = Random.secure();
  final b = List.generate(16, (_) => r.nextInt(256));
  b[6] = (b[6] & 15) | 64;
  b[8] = (b[8] & 63) | 128;
  final h = b.map((n) => n.toRadixString(16).padLeft(2, '0')).join();
  return '${h.substring(0, 8)}-${h.substring(8, 12)}-${h.substring(12, 16)}-${h.substring(16, 20)}-${h.substring(20)}';
}

Future<Map<String, dynamic>> commerceRequest(String path,
    {Map<String, dynamic>? body}) async {
  PendingOperation? pending;
  if (body != null &&
      [
        'commerce/purchase',
        'coins/share',
        'earnings/withdraw',
        'live/rooms/gift',
        'live/event-requests'
      ].contains(path)) {
    final payload = Map<String, dynamic>.from(body)
      ..remove('client_key')
      ..remove('request_key')
      ..remove('idempotency_key');
    pending = await PendingOperationStore.instance.acquire(path, payload);
    body = {
      ...payload,
      ((path == 'live/rooms/gift' || path == 'live/event-requests')
          ? 'client_key'
          : path == 'commerce/purchase'
              ? 'idempotency_key'
              : 'request_key'): pending.key
    };
  }
  final uri = Uri.parse('${ConstRes.aBaseUrl}$path');
  final headers = ApiProvider().authHeaders()
    ..['Content-Type'] = 'application/json';
  final r = await (body == null
          ? http.get(uri, headers: headers)
          : http.post(uri, headers: headers, body: jsonEncode(body)))
      .timeout(const Duration(seconds: 35));
  final data = jsonDecode(r.body);
  if (data is! Map<String, dynamic>) throw StateError('Invalid response');
  if (pending != null &&
      data['status'] == true &&
      r.statusCode >= 200 &&
      r.statusCode < 300) {
    await PendingOperationStore.instance.complete(pending);
  }
  if (data['errors'] is Map && (data['errors'] as Map).isNotEmpty) {
    final first = (data['errors'] as Map).values.first;
    data['message'] = first is List ? first.join(' ') : '$first';
  }
  if ((path == 'premium/status' || path == 'premium/settings') &&
      data['status'] == true)
    premiumAdsHidden.value = data['data']?['hide_ads'] == true;
  if (path == 'commerce/purchase' && data['status'] == true)
    unawaited(commerceRequest('premium/status')
        .catchError((_) => <String, dynamic>{}));
  return data;
}

Future<bool> confirmAccountPurchase(BuildContext context,
    {required String title,
    required String kind,
    required String itemId,
    required String currency,
    required int amount,
    int? periodDays,
    String? idempotencyKey}) async {
  final yes = await showDialog<bool>(
      context: context,
      builder: (c) => AlertDialog(
              title: Text(title),
              content: Text(
                  'Pay $currency ${currency == 'USD' ? (amount / 100).toStringAsFixed(2) : amount} from your Wallet${periodDays == null ? '' : ' for $periodDays days'}. ${kind == 'plan' && currency == 'UGX' ? 'A 6.75% Service Fee is added to plan upgrades. ' : ''}This is a one-time purchase.'),
              actions: [
                TextButton(
                    onPressed: () => Navigator.pop(c, false),
                    child: const Text('Cancel')),
                FilledButton(
                    onPressed: () => Navigator.pop(c, true),
                    child: const Text('Confirm purchase'))
              ]));
  if (yes != true) return false;
  try {
    final r = await commerceRequest('commerce/purchase', body: {
      'kind': kind,
      'item_id': itemId,
      'currency_code': currency,
      'expected_amount_minor': amount,
      'idempotency_key': idempotencyKey ?? purchaseKey(),
      if (periodDays != null) 'period_days': periodDays
    });
    if (!context.mounted) return false;
    ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text('${r['message'] ?? 'Purchase unavailable'}')));
    if (r['status'] != true && '${r['message']}'.contains('balance'))
      await Get.to(() => AccountWalletScreen(initialTopup: currency == 'UGX'),
          preventDuplicates: false);
    return r['status'] == true;
  } catch (_) {
    if (context.mounted)
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(
          content: Text(
              'Connection interrupted. Check your account history before retrying.')));
    return false;
  }
}

/// Keep the same request identity across an unconfirmed retry, but never reuse
/// it when the person changes the submitted details.
class SubmissionIdentity {
  String? _payload, _key;
  String forPayload(Map<String, dynamic> body) {
    final encoded = jsonEncode(body);
    if (encoded != _payload) {
      _payload = encoded;
      _key = purchaseKey();
    }
    return _key!;
  }
}
