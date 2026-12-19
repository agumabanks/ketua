import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:ketua_ui/screen/self_hosted_live/live_rooms_screen.dart';
import 'package:ketua_ui/utils/ketua_theme.dart';
import 'package:ketua_ui/screen/explore_screen/events_hub_screen.dart';

void main() {
  testWidgets('all four event tabs fit a narrow phone and support larger text',
      (t) async {
    t.view.physicalSize = const Size(320, 640);
    t.view.devicePixelRatio = 1;
    addTearDown(t.view.resetPhysicalSize);
    addTearDown(t.view.resetDevicePixelRatio);
    Future<void> show(double scale) => t.pumpWidget(MaterialApp(
        theme: KetuaTheme.dark,
        home: MediaQuery(
            data: MediaQueryData(textScaler: TextScaler.linear(scale)),
            child: const DefaultTabController(
                length: 4,
                child: Scaffold(
                    appBar: null,
                    body: Align(
                        alignment: Alignment.topCenter,
                        child: EventsHubTabs()))))));
    await show(1);
    await t.pumpAndSettle();
    for (final label in ['Live now', 'VIP rooms', 'Upcoming', 'My tickets']) {
      final rect = t.getRect(find.text(label));
      expect(rect.left, greaterThanOrEqualTo(0));
      expect(rect.right, lessThanOrEqualTo(320));
    }
    await t.tap(find.text('My tickets'));
    await t.pumpAndSettle();
    await show(1.5);
    await t.pumpAndSettle();
    expect(t.widget<TabBar>(find.byType(TabBar)).isScrollable, isTrue);
    await t.ensureVisible(find.text('My tickets'));
    await t.tap(find.text('My tickets'));
    await t.pumpAndSettle();
    expect(t.takeException(), isNull);
  });
  testWidgets('VIP entry stays readable on a narrow phone with larger text',
      (t) async {
    t.view.physicalSize = const Size(320, 640);
    t.view.devicePixelRatio = 1;
    addTearDown(t.view.resetPhysicalSize);
    addTearDown(t.view.resetDevicePixelRatio);
    await t.pumpWidget(MaterialApp(
        theme: KetuaTheme.dark,
        home: MediaQuery(
            data: const MediaQueryData(
                size: Size(320, 640), textScaler: TextScaler.linear(1.5)),
            child: LiveRoomsScreen(
                embedded: true,
                vipOnly: true,
                loader: () async => {
                      'status': true,
                      'available': true,
                      'can_host': false,
                      'allowance': {'remaining': 2, 'unlimited': false},
                      'data': [
                        {
                          'id': 'test-room',
                          'host_id': 50,
                          'private': true,
                          'title': 'An evening with our community',
                          'amount_minor': 1000000,
                          'currency_code': 'UGX'
                        }
                      ]
                    }))));
    await t.pumpAndSettle();
    expect(t.getSize(find.text('VIP rooms')).height, lessThan(100));
    expect(find.textContaining('free entries left'), findsNothing);
    await t.ensureVisible(find.text('Get ticket'));
    await t.pumpAndSettle();
    final cta = t.getRect(find.text('Get ticket'));
    expect(cta.left, greaterThanOrEqualTo(0));
    expect(cta.right, lessThanOrEqualTo(320));
    expect(t.takeException(), isNull);
    await t.pumpWidget(const SizedBox());
  });
}
