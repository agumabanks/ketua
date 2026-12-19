import 'package:ketua_ui/screen/self_hosted_live/live_request_queue.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:ketua_ui/model/setting_model.dart';
import 'package:ketua_ui/screen/self_hosted_live/start_live_screen.dart';
import 'package:ketua_ui/screen/self_hosted_live/live_gift_sheet.dart';
import 'package:ketua_ui/screen/self_hosted_live/live_stage_screen.dart';
import 'package:ketua_ui/utils/ketua_theme.dart';

void main() {
  testWidgets('start live stays usable on a narrow phone with a keyboard',
      (t) async {
    t.view.physicalSize = const Size(320, 640);
    t.view.devicePixelRatio = 1;
    addTearDown(t.view.resetPhysicalSize);
    addTearDown(t.view.resetDevicePixelRatio);
    Map<String, dynamic>? result;
    await t.pumpWidget(MaterialApp(
        theme: KetuaTheme.dark,
        home: Builder(
            builder: (c) => Scaffold(
                body: TextButton(
                    onPressed: () async {
                      result = await Navigator.push(
                          c,
                          MaterialPageRoute(
                              builder: (_) => MediaQuery(
                                  data: const MediaQueryData(
                                      size: Size(320, 640),
                                      textScaler: TextScaler.linear(1.3),
                                      viewInsets: EdgeInsets.only(bottom: 220)),
                                  child: const StartLiveScreen())));
                    },
                    child: const Text('Open'))))));
    await t.tap(find.text('Open'));
    await t.pumpAndSettle();
    await t.scrollUntilVisible(find.byType(TextFormField), 150,
        scrollable: find.byType(Scrollable).first);
    await t.enterText(find.byType(TextFormField).first, 'Friday acoustic');
    await t.scrollUntilVisible(find.text('Go live'), 200,
        scrollable: find.byType(Scrollable).first);
    await t.tap(find.text('Go live'));
    await t.pumpAndSettle();
    expect(result?['title'], 'Friday acoustic');
    expect(result?['amount_minor'], 0);
    expect(result?['private'], false);
    expect(t.takeException(), isNull);
  });
  testWidgets('gift request confirms immediate cost and returns a private note',
      (t) async {
    final tip = Gifts(id: 7, name: 'Coin tip', coinPrice: 1)..isTip = true;
    LiveGiftSelection? result;
    await t.pumpWidget(MaterialApp(
        theme: KetuaTheme.dark,
        home: Builder(
            builder: (c) => Scaffold(
                body: TextButton(
                    onPressed: () async {
                      result = await showModalBottomSheet<LiveGiftSelection>(
                          context: c,
                          isScrollControlled: true,
                          builder: (_) => LiveGiftSheet(
                              gifts: [tip],
                              wallet: 1000,
                              request: true,
                              addCoins: () {}));
                    },
                    child: const Text('Open'))))));
    await t.tap(find.text('Open'));
    await t.pumpAndSettle();
    await t.enterText(find.byType(TextField).first, '125');
    await t.enterText(find.byType(TextField).last, 'Play a song');
    expect(
        find.text('Charged now as a gift. Requests are optional for the host.'),
        findsOneWidget);
    await t.ensureVisible(find.text('Send · 125 coins'));
    await t.tap(find.text('Send · 125 coins'));
    await t.pumpAndSettle();
    expect(result?.total, 125);
    expect(result?.note, 'Play a song');
    expect(t.takeException(), isNull);
  });
  testWidgets('insufficient coins cannot submit a gift', (t) async {
    final gift = Gifts(id: 1, name: 'Rose', coinPrice: 10);
    await t.pumpWidget(MaterialApp(
        theme: KetuaTheme.dark,
        home: Scaffold(
            body: LiveGiftSheet(gifts: [gift], wallet: 5, addCoins: () {}))));
    await t.ensureVisible(find.text('Send · 10 coins'));
    await t.tap(find.text('Send · 10 coins'));
    await t.pump();
    expect(find.text('Add coins to send this gift.'), findsOneWidget);
  });
  testWidgets('gift celebration respects reduced motion', (t) async {
    await t.pumpWidget(MaterialApp(
        home: MediaQuery(
            data: const MediaQueryData(disableAnimations: true),
            child: Scaffold(
                body: GiftCelebration(event: const {
              'id': 1,
              'name': 'Viewer',
              'gift': {'gift_name': 'Rose', 'quantity': 2, 'coins': 20}
            })))));
    await t.pump();
    expect(find.text('Rose ×2'), findsOneWidget);
    expect(t.hasRunningAnimations, isFalse);
    expect(t.takeException(), isNull);
  });
  testWidgets('an open request queue updates from incoming status snapshots',
      (t) async {
    final feed = ValueNotifier<List<Map<String, dynamic>>>([
      {
        'id': 1,
        'name': 'Viewer',
        'body': 'A song please',
        'gift': {'coins': 25},
        'request_state': 'sent'
      }
    ]);
    addTearDown(feed.dispose);
    await t.pumpWidget(MaterialApp(
        theme: KetuaTheme.dark,
        home: Scaffold(
            body: LiveRequestQueue(
                requests: feed,
                host: true,
                onChange: (id, state) async => true))));
    expect(find.text('Accept'), findsOneWidget);
    feed.value = [
      {...feed.value.first, 'request_state': 'declined'}
    ];
    await t.pump();
    expect(find.text('Declined'), findsOneWidget);
    expect(find.text('Accept'), findsNothing);
    expect(find.text('Decline'), findsNothing);
    feed.value = [
      {...feed.value.first, 'request_state': 'accepted'}
    ];
    await t.pump();
    expect(find.text('Mark done'), findsOneWidget);
    feed.value = [
      {...feed.value.first, 'request_state': 'completed'}
    ];
    await t.pump();
    expect(find.text('Done'), findsOneWidget);
    expect(find.text('Mark done'), findsNothing);
  });
  testWidgets(
      'VIP setup requires a positive price and cannot switch to free entry',
      (t) async {
    t.view.physicalSize = const Size(600, 1600);
    t.view.devicePixelRatio = 1;
    addTearDown(t.view.resetPhysicalSize);
    addTearDown(t.view.resetDevicePixelRatio);
    Map<String, dynamic>? result;
    await t.pumpWidget(MaterialApp(
        theme: KetuaTheme.dark,
        home: Builder(
            builder: (c) => Scaffold(
                body: TextButton(
                    onPressed: () async {
                      result = await Navigator.push(
                          c,
                          MaterialPageRoute(
                              builder: (_) => const StartLiveScreen()));
                    },
                    child: const Text('Open'))))));
    await t.tap(find.text('Open'));
    await t.pumpAndSettle();
    await t.enterText(find.byType(TextFormField).first, 'QA paid VIP');
    await t.tap(find.text('VIP'));
    await t.pumpAndSettle();
    final toggle = t.widget<SwitchListTile>(find.widgetWithText(SwitchListTile, 'Ticketed entry'));
    expect(toggle.value, isTrue);
    expect(toggle.onChanged, isNull);
    await t.tap(find.text('Go live'));
    await t.pump();
    expect(result, isNull);
    expect(find.text('Enter UGX 1–1,000,000.'), findsOneWidget);
    await t.enterText(find.byType(TextFormField).last, '1000');
    await t.tap(find.text('Go live'));
    await t.pumpAndSettle();
    expect(result?['private'], isTrue);
    expect(result?['amount_minor'], 1000);
  });
}
