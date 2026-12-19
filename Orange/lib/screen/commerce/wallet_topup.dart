import 'dart:convert';
import 'package:ketua_ui/service/pending_operation_store.dart';

/// The encrypted journal covers the gap between sending a payment and
/// receiving its order ID. Never persist full payer details on the device.
class WalletTopup {
  static const scope = 'payments/topup';

  static String? ugandaPhone(String input) {
    final compact = input.replaceAll(RegExp(r'[\s()-]'), '');
    final match = RegExp(r'^(?:0|\+?256)(7\d{8})$').firstMatch(compact);
    return match == null ? null : '256${match[1]}';
  }

  static Future<PendingOperation> prepare(
          int amount, String provider, String? phone) =>
      PendingOperationStore.instance.acquire(scope, {
        'amount_minor': amount,
        'payment_provider': provider,
        if (phone != null) 'phone_last4': phone.substring(phone.length - 4),
      });

  static Map<String, dynamic> unresolved(PendingOperation pending) => {
        ...jsonDecode(pending.signature) as Map<String, dynamic>,
        'idempotency_key': pending.key,
        'next_action': 'check_status',
      };

  static Uri? pesapalUrl(dynamic raw) {
    final url = raw is String ? Uri.tryParse(raw) : null;
    if (url == null ||
        url.scheme != 'https' ||
        url.userInfo.isNotEmpty ||
        url.port != 443 ||
        !['pay.pesapal.com', 'cybqa.pesapal.com'].contains(url.host)) {
      return null;
    }
    return url;
  }
}
