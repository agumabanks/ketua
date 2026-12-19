import 'dart:async';
import 'package:ketua_ui/screen/self_hosted_live/start_live_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:ketua_ui/screen/self_hosted_live/live_rooms_screen.dart';
import 'package:ketua_ui/service/share_manager.dart';
import 'package:ketua_ui/utils/const_res.dart';

Map<String, dynamic> catalog(List<Map<String, dynamic>> rooms) =>
    {'status': true, 'available': true, 'data': rooms};
Map<String, dynamic> live(String title, {bool vip = false}) => {
      'id': '56c76836-aad1-40f1-89fe-55b91e073251',
      'title': title,
      'private': vip,
      'amount_minor': vip ? 1000 : 0,
      'currency_code': 'UGX',
      'ticket_owned': false
    };
void main() {
  testWidgets(
      'a new VIP broadcast appears in Live now without pulling and disappears after ending',
      (t) async {
    t.binding.handleAppLifecycleStateChanged(AppLifecycleState.resumed);
    var rows = <Map<String, dynamic>>[];
    var calls = 0;
    await t.pumpWidget(MaterialApp(home: LiveRoomsScreen(loader: () async {
      calls++;
      return catalog(rows);
    })));
    await t.pumpAndSettle();
    expect(find.text('The stage is quiet'), findsOneWidget);
    rows = [live('A new VIP show', vip: true)];
    await t.pump(const Duration(seconds: 5));
    await t.pump();
    expect(find.text('A new VIP show'), findsOneWidget);
    expect(calls, 2);
    rows = [];
    await t.pump(const Duration(seconds: 5));
    await t.pump();
    expect(find.text('A new VIP show'), findsNothing);
    await t.pumpWidget(const SizedBox());
  });
  testWidgets(
      'hidden tabs do no polling and refresh immediately when selected or resumed',
      (t) async {
    var calls = 0;
    Future<Map<String, dynamic>> loader() async {
      calls++;
      return catalog([]);
    }

    await t.pumpWidget(
        MaterialApp(home: LiveRoomsScreen(active: false, loader: loader)));
    await t.pump(const Duration(seconds: 20));
    expect(calls, 0);
    await t.pumpWidget(
        MaterialApp(home: LiveRoomsScreen(active: true, loader: loader)));
    await t.pumpAndSettle();
    expect(calls, 1);
    t.binding.handleAppLifecycleStateChanged(AppLifecycleState.paused);
    await t.pump(const Duration(seconds: 10));
    expect(calls, 1);
    t.binding.handleAppLifecycleStateChanged(AppLifecycleState.resumed);
    await t.pump();
    expect(calls, 2);
    await t.pumpWidget(const SizedBox());
  });
  testWidgets('slow discovery refreshes never overlap', (t) async {
    var calls = 0;
    final pending = Completer<Map<String, dynamic>>();
    await t.pumpWidget(MaterialApp(home: LiveRoomsScreen(loader: () {
      calls++;
      return pending.future;
    })));
    await t.pump(const Duration(seconds: 10));
    expect(calls, 1);
    pending.complete(catalog([]));
    await t.pumpAndSettle();
    await t.pumpWidget(const SizedBox());
  });
  test('live links accept only the Ketua HTTPS origin and UUID room IDs', () {
    const id = '56c76836-aad1-40f1-89fe-55b91e073251';
    expect(ShareManager.liveRoomFromUri(Uri.parse('${ConstRes.base}live/$id')),
        id);
    for (final url in [
      'https://evil.example/live/$id',
      'http://ketua.sanaa.co/live/$id',
      'https://ketua.sanaa.co/live/not-a-room',
      'https://someone@ketua.sanaa.co/live/$id'
    ]) {
      expect(ShareManager.liveRoomFromUri(Uri.parse(url)), isNull);
    }
  });
  testWidgets(
      'link-only setup never tells the host their show is publicly listed',
      (t) async {
    await t.pumpWidget(const MaterialApp(home: StartLiveScreen()));
    await t.pumpAndSettle();
    final toggle =
        find.widgetWithText(SwitchListTile, 'Only people with the link');
    await t.ensureVisible(toggle);
    await t.tap(toggle);
    await t.pumpAndSettle();
    await t.scrollUntilVisible(
        find.text('Only people with your link can open this live.'), 150,
        scrollable: find.byType(Scrollable).first);
    expect(find.text('People can find you in Events & Tickets.'), findsNothing);
    expect(find.text('Only people with your link can open this live.'),
        findsOneWidget);
  });
  testWidgets('an ended shared show removes its join card on refresh',
      (t) async {
    t.binding.handleAppLifecycleStateChanged(AppLifecycleState.resumed);
    var ended = false;
    await t.pumpWidget(MaterialApp(
        home: LiveRoomsScreen(
      sharedRoomId: '56c76836-aad1-40f1-89fe-55b91e073251',
      loader: () async => ended
          ? {'status': false, 'code': 'live_unavailable'}
          : catalog([live('Private test show')]),
    )));
    await t.pumpAndSettle();
    expect(find.text('Private test show'), findsOneWidget);
    ended = true;
    await t.pump(const Duration(seconds: 5));
    await t.pump();
    expect(find.text('Private test show'), findsNothing);
    expect(find.text('Live unavailable'), findsOneWidget);
    expect(find.text('Could not load live rooms. Pull down to retry.'),
        findsNothing);
    await t.pumpWidget(const SizedBox());
  });
  testWidgets('test accounts explain their restricted live audience',
      (t) async {
    await t.pumpWidget(MaterialApp(
        home: LiveRoomsScreen(
      loader: () async => {...catalog([]), 'test_mode': true},
    )));
    await t.pumpAndSettle();
    expect(
        find.text(
            'Test account · Lives are visible only to other test accounts.'),
        findsOneWidget);
    await t.pumpWidget(const SizedBox());
  });
}
