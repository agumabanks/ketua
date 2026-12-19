import 'package:calendar_date_picker2/calendar_date_picker2.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:get/get.dart';
import 'package:ketua_ui/common/common_fun.dart';

void main() {
  testWidgets('birthday picker enforces the adult cutoff and ignores cancel',
      (tester) async {
    DateTime? selected;
    await tester.pumpWidget(GetMaterialApp(
      home: Scaffold(body: Builder(builder: (context) {
        return TextButton(
          onPressed: () => CommonFun.showDatePicker(context, DateTime.now(),
              onDateSelected: (date) => selected = date),
          child: const Text('Choose birthday'),
        );
      })),
    ));

    await tester.tap(find.text('Choose birthday'));
    await tester.pumpAndSettle();
    final picker =
        tester.widget<CalendarDatePicker2>(find.byType(CalendarDatePicker2));
    final now = DateTime.now();
    final lastDay = DateTime(now.year - 18, now.month + 1, 0).day;
    expect(
        picker.config.lastDate,
        DateTime(
            now.year - 18, now.month, now.day > lastDay ? lastDay : now.day));
    await tester.tap(find.text('CANCEL'));
    await tester.pumpAndSettle();
    expect(selected, isNull);

    await tester.tap(find.text('Choose birthday'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('OK'));
    await tester.pumpAndSettle();
    expect(selected, picker.config.lastDate);
  });
}
