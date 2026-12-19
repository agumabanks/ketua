import 'dart:async';
import 'package:flutter_test/flutter_test.dart';
import 'package:ketua_ui/service/live_gift_service.dart';

void main() {
  test('no animation or success when the payment is rejected', () async {
    var animated = false;
    final service = LiveGiftService(
        send: (g, h, p) async =>
            {'status': false, 'message': 'Insufficient coins'});
    await expectLater(
        service.deliver(1, 2, 50, (id) async {
          animated = true;
        }),
        throwsStateError);
    expect(animated, false);
    expect(service.busy, false);
  });
  test(
      'ledger receipt precedes animation and animation failure does not undo delivery',
      () async {
    final service = LiveGiftService(send: (g, h, p) async {
      expect([g, h, p], [1, 2, 50]);
      return {'status': true, 'wallet': 20, 'transaction_id': 37};
    });
    final result = await service.deliver(1, 2, 50, (id) async {
      expect(id, 37);
      throw StateError('Firestore offline');
    });
    expect(result!['wallet'], 20);
    expect(service.busy, false);
  });
  test('concurrent taps create a single gift request', () async {
    var calls = 0;
    final pending = Completer<Map<String, dynamic>>();
    final service = LiveGiftService(send: (g, h, p) {
      calls++;
      return pending.future;
    });
    final first = service.deliver(1, 2, 50, (id) async {});
    expect(await service.deliver(1, 2, 50, (id) async {}), isNull);
    pending.complete({'status': true, 'wallet': 20, 'transaction_id': 1});
    await first;
    expect(calls, 1);
  });
}
