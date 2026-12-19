import 'dart:async';
import 'dart:io';
import 'dart:ui' as ui;
import 'package:firebase_auth/firebase_auth.dart';
import 'package:flutter/material.dart';
import 'package:flutter/rendering.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:get/get.dart';
import 'package:google_sign_in/google_sign_in.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:ketua_ui/api_provider/api_provider.dart';
import 'package:ketua_ui/generated/l10n.dart';
import 'package:ketua_ui/screen/auth_screen/auth_screen.dart';
import 'package:ketua_ui/screen/auth_screen/auth_screen_view_model.dart';
import 'package:ketua_ui/screen/auth_screen/phone_number_input.dart';
import 'package:ketua_ui/screen/auth_screen/phone_sign_in_screen.dart';
import 'package:ketua_ui/service/google_auth_service.dart';
import 'package:ketua_ui/utils/ketua_theme.dart';

class PreviewAuthModel extends AuthScreenViewModel {
  int calls = 0;
  Future<UserCredential> Function()? authenticate;
  @override
  void init(int index) {}
  @override
  Future<UserCredential> signInWithGoogle() {
    calls++;
    return authenticate?.call() ??
        Future.error(const GoogleSignInException(
            code: GoogleSignInExceptionCode.canceled));
  }
}

void main() {
  setUpAll(() async {
    for (final name in [
      'gilroy',
      'gilroy_bold',
      'gilroy_heavy',
      'gilroy_semibold'
    ]) {
      final path = name == 'gilroy' ? 'gilroy_reguler' : name;
      await (FontLoader(name)
            ..addFont(rootBundle.load('assets/fonts/$path.ttf')))
          .load();
    }
    await (FontLoader('MaterialIcons')
          ..addFont(rootBundle.load('fonts/MaterialIcons-Regular.otf')))
        .load();
  });
  setUp(() async => S.load(const Locale('en')));
  tearDown(() => Get.reset());

  test(
      'local, international, trunk-prefix and significant Italian zeros normalize correctly',
      () {
    expect(
        parseAccountPhone('0700 000 001', 'UG').international, '+256700000001');
    expect(parseAccountPhone('+256 (700) 000-001', 'KE').international,
        '+256700000001');
    expect(
        parseAccountPhone('07400 123456', 'GB').international, '+447400123456');
    expect(parseAccountPhone('030 123456', 'DE').international, '+4930123456');
    expect(
        parseAccountPhone('06 12345678', 'IT').international, '+390612345678');
    expect(() => parseAccountPhone('0700bad', 'UG'), throwsFormatException);
    expect(() => parseAccountPhone('123', 'UG'), throwsFormatException);
  });

  test('Google SDK initialization is shared across repeated attempts',
      () async {
    var initializations = 0;
    final service = GoogleAuthService(
        initialize: () async {
          initializations++;
        },
        authenticate: () async => throw const GoogleSignInException(
            code: GoogleSignInExceptionCode.canceled));
    for (var i = 0; i < 2; i++)
      await expectLater(
          service.signIn(), throwsA(isA<GoogleSignInException>()));
    expect(initializations, 1);
  });

  test(
      'Google cancellation and double taps clear busy state without opening dialogs',
      () async {
    final pending = Completer<UserCredential>();
    final model = PreviewAuthModel()..authenticate = () => pending.future;
    final first = model.onGoogleTap(), second = model.onGoogleTap();
    expect(model.googleBusy, true);
    expect(model.calls, 1);
    pending.completeError(
        const GoogleSignInException(code: GoogleSignInExceptionCode.canceled));
    await Future.wait([first, second]);
    expect(model.googleBusy, false);
    expect(model.authError, isNull);
    model.dispose();
  });

  testWidgets('Google failure leaves an inline retry and phone option usable',
      (tester) async {
    final model = PreviewAuthModel()
      ..authenticate = () async =>
          throw FirebaseAuthException(code: 'network-request-failed');
    await tester.pumpWidget(GetMaterialApp(
        theme: KetuaTheme.dark, home: AuthScreen(viewModel: model)));
    await tester.scrollUntilVisible(
        find.text(S.current.continueWithGoogle), 200,
        scrollable: find.byType(Scrollable).first);
    await tester.tap(find.text(S.current.continueWithGoogle));
    await tester.pumpAndSettle();
    expect(find.text('Check your connection and try Google again.'),
        findsOneWidget);
    expect(model.googleBusy, false);
    expect(Get.isDialogOpen != true, true);
    expect(find.text('Continue with phone'), findsOneWidget);
  });

  testWidgets('local phone input sends one canonical number to account lookup',
      (tester) async {
    String? sent;
    final api = ApiProvider(client: MockClient((request) async {
      sent = request.bodyFields['phone'];
      return http.Response('{"status":true,"next":"register"}', 200);
    }));
    await tester.pumpWidget(GetMaterialApp(
        theme: KetuaTheme.dark, home: PhoneSignInScreen(apiProvider: api)));
    await tester.enterText(
        find.byKey(const ValueKey('phone-number')), '0700 000 001');
    await tester.ensureVisible(find.text('Continue'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Continue'));
    await tester.pumpAndSettle();
    expect(sent, '+256700000001');
    expect(find.text('Make it yours.'), findsOneWidget);
    expect(find.text('Confirm password'), findsOneWidget);
  });

  testWidgets(
      'country search switches the calling code without requesting location',
      (tester) async {
    await tester.pumpWidget(GetMaterialApp(
        theme: KetuaTheme.dark, home: const PhoneSignInScreen()));
    await tester.ensureVisible(find.text('Uganda'));
    await tester.tap(find.text('Uganda'));
    await tester.pumpAndSettle();
    final search =
        find.widgetWithText(TextField, 'Search country or calling code');
    await tester.enterText(search, 'United Kingdom');
    await tester.pumpAndSettle();
    await tester.tap(find.text('United Kingdom').last);
    await tester.pumpAndSettle();
    expect(find.text('United Kingdom'), findsOneWidget);
    expect(find.text('+44'), findsWidgets);
  });

  for (final phone in [false, true]) {
    testWidgets(
        '${phone ? 'phone' : 'landing'} auth fits small screens and large text with keyboard',
        (tester) async {
      tester.view.physicalSize = const Size(320, 720);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      await tester.pumpWidget(GetMaterialApp(
          theme: KetuaTheme.dark,
          builder: (context, child) => MediaQuery(
              data: MediaQuery.of(context).copyWith(
                  textScaler: TextScaler.linear(1.8),
                  viewInsets: EdgeInsets.only(bottom: phone ? 240 : 0)),
              child: child!),
          home: phone
              ? const PhoneSignInScreen()
              : AuthScreen(viewModel: PreviewAuthModel())));
      await tester.pumpAndSettle();
      await tester.scrollUntilVisible(
          find.text(phone ? 'Continue' : 'Continue with phone'), 220,
          scrollable: find.byType(Scrollable).first);
      expect(tester.takeException(), isNull);
    });
  }

  testWidgets('export auth design previews', (tester) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    for (final phone in [false, true]) {
      await tester.pumpWidget(const SizedBox());
      final key = GlobalKey();
      await tester.pumpWidget(RepaintBoundary(
          key: key,
          child: GetMaterialApp(
              theme: KetuaTheme.dark,
              home: phone
                  ? const PhoneSignInScreen()
                  : AuthScreen(viewModel: PreviewAuthModel()))));
      await tester.pumpAndSettle();
      if (Platform.environment['KETUA_CAPTURE_AUTH'] == '1') {
        final boundary =
            key.currentContext!.findRenderObject()! as RenderRepaintBoundary;
        await tester.runAsync(() async {
          final rendered = await boundary.toImage(pixelRatio: 2);
          final data =
              await rendered.toByteData(format: ui.ImageByteFormat.png);
          await File('/tmp/ketua-auth-${phone ? 'phone' : 'landing'}.png')
              .writeAsBytes(data!.buffer.asUint8List());
          rendered.dispose();
        });
      }
    }
  });
}
