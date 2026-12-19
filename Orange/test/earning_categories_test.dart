import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:get/get.dart';
import 'package:ketua_ui/screen/profile_screen/earnings_withdrawal_screen.dart';

Map<String, dynamic> summary() => {
      'status': true,
      'data': {
        'earner_status': 'not_requested',
        'withdrawals_enabled': false,
        'balances': [],
        'withdrawals': [],
        'applications': [],
        'service_categories': {
          'creator': 'Creator content',
          'airstay': 'AirStay',
          'spa': 'Massage & spa',
        },
      },
    };

void main() {
  testWidgets(
    'select services, go back, edit the selection and send the application',
    (tester) async {
      Map<String, dynamic>? sent;
      String? endpoint;
      await tester.pumpWidget(
        GetMaterialApp(
          home: EarningsWithdrawalScreen(
            loader: () async => summary(),
            sender: (path, body) async {
              endpoint = path;
              sent = body;
              return {'status': true};
            },
          ),
        ),
      );
      await tester.pumpAndSettle();
      expect(
        tester
            .widget<FilledButton>(find.widgetWithText(FilledButton, 'Continue'))
            .onPressed,
        isNull,
      );
      await tester.tap(find.text('Rent out a room'));
      await tester.tap(find.text('Share paid content'));
      await tester.pump();
      await tester.tap(find.text('Continue (2)'));
      await tester.pumpAndSettle();
      await tester.enterText(
        find.byType(TextField).first,
        'I rent out my guest room.',
      );
      await tester.pageBack();
      await tester.pumpAndSettle();
      await tester.tap(find.text('Share paid content'));
      await tester.pump();
      await tester.tap(find.text('Continue'));
      await tester.pumpAndSettle();
      expect(find.text('I rent out my guest room.'), findsOneWidget);
      await tester.enterText(
        find.byType(TextField).last,
        'I own and maintain the room.',
      );
      await tester.ensureVisible(find.text('Send application'));
      await tester.tap(find.text('Send application'));
      await tester.pumpAndSettle();
      expect(endpoint, 'earnings/apply');
      expect(sent, {
        'categories': ['airstay'],
        'note': 'I rent out my guest room.',
        'reason': 'I own and maintain the room.',
      });
      expect(find.text('Choose a service'), findsOneWidget);
    },
  );
  testWidgets('a category link preserves its choice and requires two answers', (
    tester,
  ) async {
    var calls = 0;
    await tester.pumpWidget(
      GetMaterialApp(
        home: EarningsWithdrawalScreen(
          initialCategory: 'spa',
          loader: () async => summary(),
          sender: (_, __) async {
            calls++;
            return {'status': true};
          },
        ),
      ),
    );
    await tester.pumpAndSettle();
    await tester.tap(find.text('Continue'));
    await tester.pumpAndSettle();
    expect(find.text('Offer a spa service'), findsOneWidget);
    await tester.tap(find.text('Send application'));
    await tester.pumpAndSettle();
    expect(calls, 0);
    expect(
      find.textContaining('at least 10 characters for each answer'),
      findsWidgets,
    );
  });
  testWidgets(
    'pending services explain the wait and approved services open their workspace',
    (tester) async {
      final response = summary();
      response['data']['applications'] = [
        {
          'category': 'creator',
          'status': 'pending',
          'review_note': 'In review',
        },
        {'category': 'airstay', 'status': 'approved'},
      ];
      await tester.pumpWidget(
        GetMaterialApp(
          home: EarningsWithdrawalScreen(loader: () async => response),
        ),
      );
      await tester.pumpAndSettle();
      expect(
        tester
            .widget<ListTile>(find.widgetWithText(ListTile, 'Rent out a room'))
            .onTap,
        isNotNull,
      );
      expect(
        tester
            .widget<ListTile>(
              find.widgetWithText(ListTile, 'Share paid content'),
            )
            .onTap,
        isNotNull,
      );
      expect(find.textContaining('Waiting for approval'), findsOneWidget);
      await tester.tap(find.text('Share paid content'));
      await tester.pumpAndSettle();
      expect(find.textContaining('You can apply for other services'), findsOneWidget);
      await tester.tap(find.text('Got it'));
      await tester.pumpAndSettle();
    },
  );
  testWidgets(
    'My earnings opens balances and star receipts, Back returns to services',
    (tester) async {
      final response = summary();
      response['data'] = <String, dynamic>{
        ...Map<String, dynamic>.from(response['data']),
        'stars_received': 2,
        'paid_stars_received': 1,
        'star_receipts': [
          {
            'id': 9,
            'funding_type': 'purchased',
            'gross_minor': 10000,
            'currency_code': 'UGX',
            'status': 'pending_payout',
            'net_minor': null,
          },
        ],
      };
      await tester.pumpWidget(
        GetMaterialApp(
          home: EarningsWithdrawalScreen(loader: () async => response),
        ),
      );
      await tester.pumpAndSettle();
      await tester.tap(find.text('Earnings'));
      await tester.pumpAndSettle();
      expect(find.text('2 Stars received'), findsOneWidget);
      await tester.tap(find.text('2 Stars received'));
      await tester.pumpAndSettle();
      expect(
        find.textContaining('Free Stars do not create cash'),
        findsOneWidget,
      );
      await tester.scrollUntilVisible(
        find.text('Star #9'),
        200,
        scrollable: find.byType(Scrollable).first,
      );
      expect(
        find.textContaining('funded before creator share'),
        findsOneWidget,
      );
      expect(find.textContaining('Pending release'), findsOneWidget);
      await tester.pageBack();
      await tester.pumpAndSettle();
      expect(find.text('Choose a service'), findsOneWidget);
    },
  );
  testWidgets(
      'approved withdrawal checks balance and sends only after confirmation',
      (tester) async {
    final response = summary();
    response['data']['earner_status'] = 'approved';
    response['data']['withdrawals_enabled'] = true;
    response['data']['balances'] = [
      {
        'currency_code': 'UGX',
        'decimals': 0,
        'available_minor': 25000,
        'pending_minor': 10000
      }
    ];
    Map<String, dynamic>? sent;
    await tester.pumpWidget(GetMaterialApp(
        home: EarningsWithdrawalScreen(
            showBalance: true,
            loader: () async => response,
            sender: (_, body) async {
              sent = body;
              return {'status': true};
            })));
    await tester.pumpAndSettle();
    await tester.enterText(
        find.byType(TextField), 'MTN 0770000000 Test recipient');
    await tester.scrollUntilVisible(find.text('Review withdrawal'), 200,
        scrollable: find.byType(Scrollable).first);
    await tester.tap(find.text('Review withdrawal'));
    await tester.pumpAndSettle();
    expect(sent, isNull);
    await tester.tap(find.text('Cancel'));
    await tester.pumpAndSettle();
    expect(sent, isNull);
    await tester.tap(find.text('Review withdrawal'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Request'));
    await tester.pumpAndSettle();
    expect(sent?['expected_amount_minor'], 25000);
    expect(sent?['currency_code'], 'UGX');
    expect(sent?['method'], 'mobile_money');
    expect(sent?['destination'], 'MTN 0770000000 Test recipient');
  });
  testWidgets('failed load has a working retry and restores service selection',
      (tester) async {
    var tries = 0;
    await tester.pumpWidget(
        GetMaterialApp(home: EarningsWithdrawalScreen(loader: () async {
      if (++tries == 1) throw Exception('offline');
      return summary();
    })));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Try again'));
    await tester.pumpAndSettle();
    expect(find.text('Choose a service'), findsOneWidget);
    expect(find.text('Rent out a room'), findsOneWidget);
  });
}
