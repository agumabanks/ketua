import 'package:ketua_ui/screen/auth_screen/phone_number_input.dart';
import 'dart:convert';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:ketua_ui/api_provider/api_provider.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:get/get.dart';
import 'package:ketua_ui/screen/auth_screen/phone_sign_in_screen.dart';
import 'package:ketua_ui/utils/ketua_theme.dart';

void main() {
  tearDown(() => Get.reset());
  for (final existing in [false, true]) {
    testWidgets('phone lookup routes existing=$existing to the correct form',
        (tester) async {
      final api = ApiProvider(
          client: MockClient((request) async => http.Response(
              jsonEncode({
                'status': true,
                'next': existing ? 'password' : 'register',
                'can_register': !existing,
              }),
              200)));
      await tester.pumpWidget(GetMaterialApp(
          theme: KetuaTheme.dark, home: PhoneSignInScreen(apiProvider: api)));
      await tester.enterText(find.byType(TextField).first, '+256700000001');
      await tester.ensureVisible(find.text('Continue'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Continue'));
      await tester.pumpAndSettle();
      expect(find.text(existing ? 'Welcome back.' : 'Make it yours.'),
          findsOneWidget);
      expect(find.text('Your name'), existing ? findsNothing : findsOneWidget);
      expect(find.text('Confirm password'),
          existing ? findsNothing : findsOneWidget);
      await tester.scrollUntilVisible(find.text('Use a different number'), 200,
          scrollable: find
              .descendant(
                  of: find.byType(ListView), matching: find.byType(Scrollable))
              .first);
      await tester.tap(find.text('Use a different number'));
      await tester.pumpAndSettle();
      expect(find.byType(TextField), findsOneWidget);
      expect(
          parseAccountPhone(
                  tester
                      .widget<TextField>(find.byType(TextField))
                      .controller!
                      .text,
                  'UG')
              .international,
          '+256700000001');
    });
  }
  testWidgets('existing phone users can open and leave SMS password recovery',
      (tester) async {
    final api = ApiProvider(
        client: MockClient((_) async =>
            http.Response('{"status":true,"next":"password"}', 200)));
    await tester.pumpWidget(GetMaterialApp(
        theme: KetuaTheme.dark, home: PhoneSignInScreen(apiProvider: api)));
    await tester.enterText(find.byType(TextField).first, '+256700000001');
    await tester.ensureVisible(find.text('Continue'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Continue'));
    await tester.pumpAndSettle();
    final scroll = find
        .descendant(
            of: find.byType(ListView), matching: find.byType(Scrollable))
        .first;
    await tester.scrollUntilVisible(find.text('Forgot password?'), 200,
        scrollable: scroll);
    await tester.tap(find.text('Forgot password?'));
    await tester.pumpAndSettle();
    expect(find.text('Confirm password'), findsOneWidget);
    expect(find.text('Your name'), findsNothing);
    await tester.scrollUntilVisible(find.text('Back to sign in'), 200,
        scrollable: scroll);
    await tester.tap(find.text('Back to sign in'));
    await tester.pumpAndSettle();
    expect(find.text('Confirm password'), findsNothing);
  });
  testWidgets('a failed lookup keeps the number editable', (tester) async {
    final api = ApiProvider(
        client: MockClient((_) async =>
            http.Response('{"status":false,"message":"Try later"}', 429)));
    await tester.pumpWidget(GetMaterialApp(
        theme: KetuaTheme.dark, home: PhoneSignInScreen(apiProvider: api)));
    await tester.enterText(find.byType(TextField).first, '+256700000001');
    await tester.ensureVisible(find.text('Continue'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Continue'));
    await tester.pumpAndSettle();
    expect(find.byType(TextField), findsOneWidget);
    expect(tester.widget<TextField>(find.byType(TextField)).enabled, true);
    expect(find.textContaining('Too many attempts'), findsOneWidget);
  });
  testWidgets('existing phone users start with phone resolution',
      (tester) async {
    await tester.pumpWidget(GetMaterialApp(
        theme: KetuaTheme.dark,
        home: const PhoneSignInScreen(initialRegistration: false)));
    expect(find.text('Continue with phone'), findsOneWidget);
    expect(find.byType(TextField), findsOneWidget);
    expect(find.text('Continue'), findsOneWidget);
    expect(find.text('Confirm password'), findsNothing);
  });
  testWidgets(
      'phone sign-in rejects an incomplete number before creating an account',
      (tester) async {
    await tester.pumpWidget(GetMaterialApp(
        theme: KetuaTheme.dark, home: const PhoneSignInScreen()));
    await tester.ensureVisible(find.text('Continue'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Continue'));
    await tester.pump();
    expect(find.textContaining('Enter a valid phone number'), findsOneWidget);
    expect(find.text('SMS code'), findsNothing);
    expect(tester.takeException(), isNull);
  });
  testWidgets('OTP off sends registration without opening SMS verification',
      (tester) async {
    Map<String, String>? registration;
    final api = ApiProvider(client: MockClient((request) async {
      if (request.url.path.endsWith('/resolve')) {
        return http.Response(
            jsonEncode(
                {'status': true, 'next': 'register', 'sms_otp_enabled': false}),
            200);
      }
      registration = request.bodyFields;
      return http.Response(
          '{"status":false,"message":"Registration reached"}', 422);
    }));
    await tester.pumpWidget(GetMaterialApp(
        theme: KetuaTheme.dark, home: PhoneSignInScreen(apiProvider: api)));
    await tester.enterText(find.byType(TextField).first, '+12025550199');
    await tester.ensureVisible(find.text('Continue'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Continue'));
    await tester.pumpAndSettle();
    expect(find.text('Enter your name and choose a password.'), findsOneWidget);
    await tester.enterText(
        find.widgetWithText(TextField, 'Your name'), 'Phone fixture');
    await tester.enterText(
        find.widgetWithText(TextField, 'Password'), 'fixture-password-123');
    await tester.enterText(find.widgetWithText(TextField, 'Confirm password'),
        'fixture-password-123');
    await tester.ensureVisible(find.text('Create account'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Create account'));
    await tester.pumpAndSettle();
    expect(registration?['phone'], '+12025550199');
    expect(registration?.containsKey('id_token'), false);
    expect(find.text('SMS code'), findsNothing);
    expect(find.text('Registration reached'), findsOneWidget);
  });
}
