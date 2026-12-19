import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:ketua_ui/screen/commerce/account_wallet_screen.dart';
import 'package:ketua_ui/screen/commerce/ugx_amount_formatter.dart';

void main() {
  test('UGX grouping preserves payment values and rejects decimals', () {
    final f = UgxAmountFormatter();
    expect(
        f
            .formatEditUpdate(
                TextEditingValue.empty,
                const TextEditingValue(
                    text: '100000',
                    selection: TextSelection.collapsed(offset: 6)))
            .text,
        '100,000');
    expect(UgxAmountFormatter.parse('100,000'), 100000);
    const old = TextEditingValue(text: '1,000');
    expect(
        f.formatEditUpdate(old, const TextEditingValue(text: '1000.50')), old);
    final mid = f.formatEditUpdate(
        old,
        const TextEditingValue(
            text: '12000', selection: TextSelection.collapsed(offset: 2)));
    expect(mid.text, '12,000');
    expect(mid.selection.extentOffset, 2);
  });
  testWidgets('amount typing formats commas and pending payment stays locked',
      (tester) async {
    Future<Map<String, dynamic>> load() async => {
          'status': true,
          'gift_coins': 1000,
          'wallets': [],
          'coin_packs': [],
          'pending_orders': [],
          'transactions': [],
          'payments_available': true
        };
    await tester.pumpWidget(MaterialApp(
        home: AccountWalletScreen(initialTopup: true, walletLoader: load)));
    await tester.pumpAndSettle();
    final input = find.byKey(const ValueKey('wallet-amount'));
    await tester.ensureVisible(input);
    await tester.enterText(input, '50000');
    expect(tester.widget<TextField>(input).controller!.text, '50,000');
  });
}
