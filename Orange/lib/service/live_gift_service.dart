import 'package:ketua_ui/api_provider/api_provider.dart';

/// A live animation is delivery feedback, never the payment itself.
class LiveGiftService {
  final Future<Map<String, dynamic>> Function(int, int, int) send;
  bool busy = false;
  LiveGiftService({Future<Map<String, dynamic>> Function(int, int, int)? send})
      : send = send ??
            ((gift, host, price) => ApiProvider().sendGift(gift, host,
                context: 'live', expectedCoinPrice: price));

  Future<Map<String, dynamic>?> deliver(int gift, int host, int price,
      Future<void> Function(int transaction) animate) async {
    if (busy) return null;
    if (gift <= 0 || host <= 0 || price <= 0) {
      throw StateError('Gift unavailable. Refresh and try again.');
    }
    busy = true;
    try {
      final result = await send(gift, host, price);
      if (result['status'] != true) {
        throw StateError(
            '${result['message'] ?? 'Gift could not be delivered.'}');
      }
      // The ledger has already committed. Animation failure must not invite
      // another purchase or make a successful payment appear to have failed.
      try {
        await animate((result['transaction_id'] as num).toInt());
      } catch (_) {}
      return result;
    } finally {
      busy = false;
    }
  }
}
