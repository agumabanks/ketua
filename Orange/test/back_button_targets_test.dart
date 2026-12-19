import 'dart:ui' show SemanticsAction;
import 'package:ketua_ui/common/ketua_navigation.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:ketua_ui/common/button/app_back_button.dart';
import 'package:ketua_ui/common/button/round_icon_button.dart';
import 'package:ketua_ui/utils/ketua_theme.dart';

void main() {
  for (final round in [false, true]) {
    testWidgets(
        '${round ? 'round' : 'plain'} back button responds around the arrow',
        (tester) async {
      var taps = 0;
      final key = GlobalKey();
      await tester.pumpWidget(MaterialApp(
          theme: KetuaTheme.dark,
          home: Scaffold(
              body: Center(
                  child: round
                      ? RoundIconButton(key: key, onTap: () => taps++)
                      : AppBackButton(key: key, onPressed: () => taps++)))));
      await tester.pumpAndSettle();
      final area = tester.getRect(find.byKey(key));
      expect(area.width, greaterThanOrEqualTo(56));
      expect(area.height, greaterThanOrEqualTo(56));
      for (final point in [
        area.topLeft + const Offset(4, 4),
        area.topRight + const Offset(-4, 4),
        area.bottomLeft + const Offset(4, -4),
        area.bottomRight + const Offset(-4, -4)
      ]) {
        await tester.tapAt(point);
        await tester.pump();
      }
      expect(taps, 4);
    });
  }
  testWidgets('expanded back area pops the current route from its outer edge',
      (tester) async {
    final navigator = GlobalKey<NavigatorState>();
    await tester.pumpWidget(MaterialApp(
        navigatorKey: navigator,
        theme: KetuaTheme.dark,
        home: const Scaffold(body: Text('Home'))));
    navigator.currentState!.push(MaterialPageRoute<void>(
        builder: (_) => Scaffold(
            appBar: AppBar(
                leading: const AppBackButton(),
                title: const Text('Details')))));
    await tester.pumpAndSettle();
    final area = tester.getRect(find.byType(AppBackButton));
    await tester.tapAt(area.topLeft + const Offset(5, 5));
    await tester.pumpAndSettle();
    expect(find.text('Home'), findsOneWidget);
    expect(find.text('Details'), findsNothing);
  });
  testWidgets('navigation exposes one actionable label per tab',
      (tester) async {
    final handle = tester.ensureSemantics();
    var selected = -1;
    await tester.pumpWidget(MaterialApp(
        theme: KetuaTheme.dark,
        home: Scaffold(
            bottomNavigationBar: KetuaNavigation(
                labels: const ['Swipe', 'Explore', 'Likes', 'Chats', 'Me'],
                selected: 0,
                onSelect: (i) => selected = i))));
    final me = find.bySemanticsLabel('Me');
    expect(me, findsOneWidget);
    expect(
        tester
            .getSemantics(me)
            .getSemanticsData()
            .hasAction(SemanticsAction.tap),
        isTrue);
    await tester.tap(me);
    await tester.pumpAndSettle();
    expect(selected, 4);
    handle.dispose();
  });
}
