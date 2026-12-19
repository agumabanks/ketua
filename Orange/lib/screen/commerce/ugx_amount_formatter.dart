import 'package:flutter/services.dart';
import 'package:intl/intl.dart';

/// Whole-shilling entry. Grouping is presentation only; payment uses integers.
class UgxAmountFormatter extends TextInputFormatter {
  static String format(int value) =>
      NumberFormat('#,##0', 'en_US').format(value);
  static int? parse(String value) => int.tryParse(value.replaceAll(',', ''));
  @override
  TextEditingValue formatEditUpdate(
      TextEditingValue oldValue, TextEditingValue newValue) {
    if (!newValue.composing.isCollapsed) return newValue;
    if (!RegExp(r'^[0-9,]*$').hasMatch(newValue.text)) return oldValue;
    final digits = newValue.text.replaceAll(',', '');
    if (digits.length > 9) return oldValue;
    if (digits.isEmpty) return const TextEditingValue();
    final formatted = format(int.parse(digits));
    final before =
        newValue.selection.extentOffset.clamp(0, newValue.text.length);
    final count = newValue.text.substring(0, before).replaceAll(',', '').length;
    var cursor = 0, seen = 0;
    while (cursor < formatted.length && seen < count) {
      if (formatted[cursor] != ',') seen++;
      cursor++;
    }
    return TextEditingValue(
        text: formatted, selection: TextSelection.collapsed(offset: cursor));
  }
}
