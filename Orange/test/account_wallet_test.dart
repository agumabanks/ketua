import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:get/get.dart';
import 'package:ketua_ui/screen/commerce/account_wallet_screen.dart';

void main() {
  testWidgets(
      'pending payment keeps its original amount and permits a new attempt',
      (tester) async {
    await tester.pumpWidget(GetMaterialApp(
        home: AccountWalletScreen(
            initialTopup: true,
            walletLoader: () async => {
                  'status': true,
                  'payments_available': true,
                  'wallets': [],
                  'gift_coins': 0,
                  'pending_orders': [
                    {
                      'id': 'order-1',
                      'idempotency_key': 'key-1',
                      'amount_minor': 10000
                    }
                  ],
                })));
    await tester.pumpAndSettle();
    expect(tester.widget<TextField>(find.byType(TextField)).readOnly, true);
    expect(tester.widget<TextField>(find.byType(TextField)).controller!.text,
        '10,000');
    expect(find.text('Resume payment'), findsOneWidget);
    final start = find.text('Start another top-up');
    await tester.ensureVisible(start);
    await tester.pumpAndSettle();
    await tester.tap(start);
    await tester.pumpAndSettle();
    expect(find.textContaining('earlier payment can still complete'),
        findsOneWidget);
    await tester.tap(find.text('Start another'));
    await tester.pumpAndSettle();
    expect(tester.widget<TextField>(find.byType(TextField)).readOnly, false);
    expect(find.text('Continue with Mobile Money'), findsOneWidget);
  });
  testWidgets(
      'Wallet opens independently and Add money returns to its overview',
      (tester) async {
    await tester.pumpWidget(GetMaterialApp(
        home: AccountWalletScreen(
            walletLoader: () async => {
                  'status': true,
                  'payments_available': true,
                  'gift_coins': 20,
                  'wallets': [
                    {'currency_code': 'UGX', 'balance_minor': 5000}
                  ],
                  'pending_orders': [],
                  'transactions': [],
                  'coin_packs': []
                })));
    await tester.pumpAndSettle();
    expect(find.text('Wallet'), findsOneWidget);
    expect(find.byType(TextField), findsNothing);
    await tester.tap(find.text('Add money'));
    await tester.pumpAndSettle();
    expect(find.byKey(const ValueKey('wallet-amount')), findsOneWidget);
    await tester.enterText(find.byType(TextField), '500');
    await tester.tap(find.text('Continue with Mobile Money'));
    await tester.pumpAndSettle();
    expect(find.text('Enter UGX 1,000–1,000,000'), findsOneWidget);
    await tester.pageBack();
    await tester.pumpAndSettle();
    expect(find.text('Wallet'), findsOneWidget);
    expect(find.byType(TextField), findsNothing);
    expect(find.text('UGX 5,000'), findsOneWidget);
  });
}
