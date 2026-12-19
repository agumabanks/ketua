import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:ketua_ui/common/event_countdown.dart';
import 'package:ketua_ui/model/setting_model.dart';
import 'package:ketua_ui/screen/self_hosted_live/live_business_widgets.dart';
import 'package:ketua_ui/utils/ketua_theme.dart';

void main() {
  testWidgets(
      'quick gifts stay visible and open a selected gift without charging',
      (t) async {
    Gifts? selected;
    var recharge = false;
    await t.pumpWidget(MaterialApp(
        theme: KetuaTheme.dark,
        home: Scaffold(
            body: QuickGiftShelf(
                gifts: [
              Gifts(id: 1, name: 'Rose', coinPrice: 10),
              Gifts(id: 2, name: 'Crown', coinPrice: 250)
            ],
                wallet: 500,
                enabled: true,
                onGift: (g) => selected = g,
                addCoins: () => recharge = true))));
    expect(find.text('Rose'), findsOneWidget);
    expect(find.text('Crown'), findsOneWidget);
    await t.tap(find.text('Rose'));
    expect(selected?.id, 1);
    await t.tap(find.text('Add coins'));
    expect(recharge, isTrue);
  });
  testWidgets('comments show the newest five and fade earlier ones', (t) async {
    final rows = List.generate(
        8,
        (i) =>
            <String, dynamic>{'id': i, 'name': 'Viewer', 'body': 'Comment $i'});
    await t.pumpWidget(
        MaterialApp(home: Scaffold(body: LiveCommentsOverlay(comments: rows))));
    expect(find.textContaining('Comment 0', findRichText: true), findsNothing);
    expect(
        find.textContaining('Comment 3', findRichText: true), findsOneWidget);
    expect(
        find.textContaining('Comment 7', findRichText: true), findsOneWidget);
    final fades =
        t.widgetList<AnimatedOpacity>(find.byType(AnimatedOpacity)).toList();
    expect(fades.length, 5);
    expect(fades.first.opacity, lessThan(fades.last.opacity));
  });
  testWidgets('viewer connected indicator can hide the public count',
      (t) async {
    await t.pumpWidget(const MaterialApp(
        home: Scaffold(
            body: LiveStatusLabel(
                online: true,
                host: false,
                showCount: false,
                viewers: 12,
                fallback: ''))));
    expect(find.text('Connected'), findsOneWidget);
    expect(find.textContaining('12'), findsNothing);
  });
  testWidgets('VIP countdown updates and never goes negative', (t) async {
    await t.pumpWidget(MaterialApp(
        home: Scaffold(
            body: EventCountdown(
                startsAt: DateTime.now().subtract(const Duration(seconds: 2)),
                vip: true))));
    expect(find.text('Starting now'), findsOneWidget);
    await t.pump(const Duration(seconds: 2));
    expect(find.text('Starting now'), findsOneWidget);
    await t.pumpWidget(const SizedBox());
  });
  testWidgets(
      'reduced motion leaves gift appreciation visible without animation',
      (t) async {
    await t.pumpWidget(const MaterialApp(
        home: MediaQuery(
            data: MediaQueryData(disableAnimations: true),
            child: Scaffold(
                body: GiftCelebration(event: {
              'id': 1,
              'name': 'Viewer',
              'gift': {'gift_name': 'Crown', 'quantity': 1, 'coins': 250}
            })))));
    expect(find.text('Crown ×1'), findsOneWidget);
    expect(t.hasRunningAnimations, isFalse);
  });
}
