import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:get/get.dart';
import 'package:ketua_ui/model/user/registration_user.dart';
import 'package:ketua_ui/screen/commerce/account_wallet_screen.dart';
import 'package:ketua_ui/screen/commerce/wallet_topup.dart';
import 'package:ketua_ui/service/pending_operation_store.dart';
import 'package:ketua_ui/service/session_manager.dart';

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  setUp(() async {
    FlutterSecureStorage.setMockInitialValues({});
    SessionManager.instance = SessionManager();
    await SessionManager.instance.setAuthToken('test-token');
    SessionManager.instance.setUser(UserData(id: 1, fullname: 'Test Payer'));
  });
  tearDown(() => Get.reset());

  test('Uganda mobile money normalization and restricted Pesapal checkout', () {
    expect(WalletTopup.ugandaPhone('0772 000 111'), '256772000111');
    expect(WalletTopup.ugandaPhone('+256 772-000-111'), '256772000111');
    for (final value in ['0771000', '1234567890', '+256772000111&']) {
      expect(WalletTopup.ugandaPhone(value), isNull);
    }
    expect(WalletTopup.pesapalUrl('https://pay.pesapal.com/order'), isNotNull);
    for (final value in [
      'https://obpay.online/',
      'http://pay.pesapal.com/',
      'https://user@pay.pesapal.com/',
      'https://pay.pesapal.com:444/'
    ]) {
      expect(WalletTopup.pesapalUrl(value), isNull);
    }
  });

  test('unacknowledged top-ups survive restart without full payer details',
      () async {
    final op = await WalletTopup.prepare(10000, 'obpay', '256772000111');
    final saved =
        (await PendingOperationStore().pending(WalletTopup.scope)).single;
    expect(saved.key, op.key);
    expect(saved.signature, isNot(contains('256772000111')));
    expect(WalletTopup.unresolved(saved)['phone_last4'], '0111');
    SessionManager.instance.setUser(UserData(id: 2));
    expect(await PendingOperationStore().pending(WalletTopup.scope), isEmpty);
  });

  Future<void> tapVisible(WidgetTester tester, String label) async {
    final finder = find.text(label);
    if (finder.evaluate().isEmpty) {
      await tester.scrollUntilVisible(finder, 160,
          scrollable: find.byType(Scrollable).first);
    }
    await tester.ensureVisible(finder);
    await tester.pumpAndSettle();
    await tester.tap(finder);
    await tester.pumpAndSettle();
  }

  for (final prompt in [true, false]) {
    testWidgets(
        'ObPay sends one confirmed request and handles prompt=$prompt without checkout redirect',
        (tester) async {
      final requests = <Map<String, dynamic>>[];
      await tester.pumpWidget(GetMaterialApp(
          home: AccountWalletScreen(
        initialTopup: true,
        walletLoader: () async => {
          'status': true,
          'payment_provider': 'obpay',
          'payments_available': true,
          'wallets': []
        },
        paymentRequest: (path, body) async {
          requests.add(body);
          expect(path, 'payments/topup');
          return {
            'status': true,
            'order_id': 'order-1',
            'payment_provider': 'obpay',
            'next_action': prompt ? 'await_prompt' : 'check_status',
            'checkout_url': null
          };
        },
      )));
      await tester.pumpAndSettle();
      await tester.enterText(
          find.byKey(const ValueKey('payer-phone')), '0772000111');
      await tapVisible(tester, 'Continue with Mobile Money');
      expect(requests, isEmpty);
      await tapVisible(tester, 'Request payment');
      expect(requests.single['phone_number'], '256772000111');
      expect(requests.single['payment_version'], 2);
      expect(requests.single['customer_name'], 'Test Payer');
      expect(find.textContaining('Approve the network prompt'),
          prompt ? findsOneWidget : findsNothing);
      expect(find.text('Check again shortly'), findsOneWidget);
      expect(find.text('Resume payment'), findsNothing);
      expect(find.text('Start another top-up'), findsNothing);
      await tester.pump(const Duration(seconds: 31));
      expect(find.text('Check payment'), findsOneWidget);
      await tester.pumpWidget(const SizedBox.shrink());
    });
  }

  testWidgets(
      'interrupted ObPay request resumes by saved key when new payments are paused',
      (tester) async {
    final saved = await WalletTopup.prepare(10000, 'obpay', '256772000111');
    final requests = <String>[];
    await tester.pumpWidget(GetMaterialApp(
        home: AccountWalletScreen(
      initialTopup: true,
      walletLoader: () async => {
        'status': true,
        'payment_provider': 'paused',
        'payments_available': false,
        'wallets': []
      },
      paymentRequest: (path, body) async {
        requests.add(path);
        expect(body, {'idempotency_key': saved.key});
        return {
          'status': true,
          'data': {
            'id': 'order-1',
            'idempotency_key': saved.key,
            'status': 'settled'
          }
        };
      },
    )));
    await tester.pumpAndSettle();
    expect(find.textContaining('Waiting for confirmation'), findsOneWidget);
    await tapVisible(tester, 'Check payment');
    expect(requests, ['payments/status']);
    expect(await PendingOperationStore.instance.pending(WalletTopup.scope),
        isEmpty);
    expect(find.text('Payment confirmed. Wallet updated.'), findsOneWidget);
  });
}
