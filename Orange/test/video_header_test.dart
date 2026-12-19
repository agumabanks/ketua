import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:ketua_ui/common/dashboard_top_bar.dart';
import 'package:ketua_ui/common/feed_tabs.dart';
import 'package:ketua_ui/utils/ketua_theme.dart';

void main() {
  testWidgets(
      'feed tabs remain readable at larger text and expose their selection',
      (tester) async {
    tester.view.physicalSize = const Size(320, 640);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    final semantics = tester.ensureSemantics();
    var selected = 0;
    await tester.pumpWidget(MaterialApp(
        theme: KetuaTheme.dark,
        home: StatefulBuilder(
            builder: (context, setState) => MediaQuery(
                data: const MediaQueryData(textScaler: TextScaler.linear(1.5)),
                child: Scaffold(
                    body: Column(children: [
                  DashboardTopBar(
                      onNotificationTap: () {},
                      onSearchTap: () {},
                      onLivesBtnClick: () {},
                      isDating: 1),
                  Row(children: [
                    Expanded(
                        child: FeedTabs(
                            selected: selected,
                            onSelect: (index) =>
                                setState(() => selected = index))),
                    IconButton(onPressed: () {}, icon: const Icon(Icons.tune)),
                    IconButton(onPressed: () {}, icon: const Icon(Icons.bolt)),
                  ]),
                ]))))));
    await tester.pumpAndSettle();
    expect(tester.takeException(), isNull);
    await tester.ensureVisible(find.text('Videos'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Videos'));
    await tester.pumpAndSettle();
    expect(selected, 1);
    expect(tester.getSize(find.widgetWithText(TextButton, 'Videos')).height,
        greaterThanOrEqualTo(48));
    expect(find.byTooltip('Search'), findsOneWidget);
    expect(find.byTooltip('Notifications'), findsOneWidget);
    expect(tester.takeException(), isNull);
    semantics.dispose();
  });
}
