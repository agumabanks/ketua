import 'package:phone_numbers_parser/phone_numbers_parser.dart';

/// Parse local and pasted international numbers using numbering-plan metadata.
PhoneNumber parseAccountPhone(String input, String countryCode) {
  if (input.trim().isEmpty || RegExp(r'[A-Za-z]').hasMatch(input))
    throw const FormatException('Enter your phone number.');
  final region = IsoCode.values.firstWhere((c) => c.name == countryCode);
  final number = PhoneNumber.parse(input.trim(), callerCountry: region);
  if (!number.isValid() ||
      !RegExp(r'^\+[1-9]\d{7,14}$').hasMatch(number.international))
    throw const FormatException('Check your phone number and country code.');
  return number;
}
