import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:ketua_ui/service/session_manager.dart';
import 'package:ketua_ui/model/user/registration_user.dart';
import 'package:ketua_ui/screen/message_screen/private_snap_viewer.dart';
import 'package:ketua_ui/service/private_chat_cache.dart';
import 'package:ketua_ui/service/privacy_navigation.dart';
import 'package:ketua_ui/service/screen_privacy.dart';
import 'package:ketua_ui/common/protected_content.dart';

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  test('saved chat history excludes private bodies and private reply previews',
      () {
    final rows = persistentChatMessages([
      {'id': 1, 'body': 'keep'},
      {'id': 2, 'view_once': true},
      {'id': 3, 'expires_at': '2026-11-08T00:00:00Z'},
      {'id': 4, 'reply_ephemeral': true, 'reply_body': 'secret'},
    ]);
    expect(rows.map((m) => m['id']), [1]);
    final deadline = DateTime.utc(2026, 11, 8);
    expect(messageExpired({'expires_at': deadline.toIso8601String()}, deadline),
        true);
    expect(messageExpired({'expires_at': null}, deadline), false);
  });
  test('capture notice belongs only to the exposed chat route', () {
    final nav = PrivacyNavigation();
    final chat = MaterialPageRoute<void>(builder: (_) => const SizedBox());
    final other = MaterialPageRoute<void>(builder: (_) => const SizedBox());
    final sheet =
        RawDialogRoute<void>(pageBuilder: (_, __, ___) => const SizedBox());
    nav.didPush(chat, null);
    expect(nav.exposes(chat), true);
    nav.didPush(sheet, chat);
    expect(nav.exposes(chat), true);
    nav.didPop(sheet, chat);
    nav.didPush(other, chat);
    expect(nav.exposes(chat), false);
    nav.didPop(other, chat);
    expect(nav.exposes(chat), true);
  });
  test('nested protection does not release the underlying secure screen',
      () async {
    final calls = <String>[];
    TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger
        .setMockMethodCallHandler(ScreenPrivacy.channel, (call) async {
      calls.add('${call.method}:${call.arguments}');
      return {'can_block_capture': true};
    });
    final service = ScreenPrivacy();
    final a = await service.protect();
    final b = await service.protect();
    await b.release();
    await b.release();
    expect(calls.where((c) => c == 'secure:{enabled: false}'), isEmpty);
    await a.release();
    expect(calls.last, 'secure:{enabled: false}');
    TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger
        .setMockMethodCallHandler(ScreenPrivacy.channel, null);
  });
  testWidgets('private content stays hidden when native protection fails',
      (tester) async {
    TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger
        .setMockMethodCallHandler(ScreenPrivacy.channel, (call) async {
      if (call.method == 'secure') throw PlatformException(code: 'unavailable');
      return {'can_block_capture': true};
    });
    await tester.runAsync(() => ScreenPrivacy.instance.initialize());
    await tester.pumpWidget(
        const MaterialApp(home: ProtectedContent(child: Text('SECRET'))));
    await tester
        .runAsync(() => Future<void>.delayed(const Duration(milliseconds: 50)));
    await tester.pump();
    expect(find.text('SECRET'), findsNothing);
    expect(find.text('Could not turn on screen protection.'), findsOneWidget);
    TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger
        .setMockMethodCallHandler(
            ScreenPrivacy.channel, (call) async => {'can_block_capture': true});
    await tester.tap(find.text('Retry'));
    await tester
        .runAsync(() => Future<void>.delayed(const Duration(milliseconds: 50)));
    await tester.pump();
    expect(find.text('SECRET'), findsOneWidget);
    await tester.pumpWidget(const SizedBox());
    await tester.pump(const Duration(milliseconds: 200));
    TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger
        .setMockMethodCallHandler(ScreenPrivacy.channel, null);
  });
  testWidgets('repeated background events close only the private viewer',
      (tester) async {
    FlutterSecureStorage.setMockInitialValues({});
    SessionManager.instance = SessionManager();
    SessionManager.instance.setUser(UserData(id: 1));
    TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger
        .setMockMethodCallHandler(
            ScreenPrivacy.channel, (call) async => {'can_block_capture': true});
    await tester.runAsync(() => ScreenPrivacy.instance.initialize());
    final navigator = GlobalKey<NavigatorState>();
    await tester.pumpWidget(MaterialApp(
        navigatorKey: navigator,
        home: const Scaffold(body: Text('Home screen'))));
    navigator.currentState!.push(MaterialPageRoute<void>(
        builder: (_) => const Scaffold(body: Text('Conversation'))));
    await tester.pumpAndSettle();
    navigator.currentState!.push(MaterialPageRoute<void>(
        builder: (_) => const PrivateSnapViewer(
            messageId: 1,
            conversationId: '1_2',
            viewOnce: false,
            mediaUrl: 'https://invalid.example/api/chat/media/1',
            mediaType: 'video')));
    await tester.pump();
    await tester
        .runAsync(() => Future<void>.delayed(const Duration(milliseconds: 50)));
    await tester.pump(const Duration(milliseconds: 400));
    tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.inactive);
    tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.paused);
    tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.resumed);
    await tester.pumpAndSettle();
    expect(find.text('Conversation'), findsOneWidget);
    expect(find.text('Home screen'), findsNothing);
    await tester.pump(const Duration(milliseconds: 200));
    TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger
        .setMockMethodCallHandler(ScreenPrivacy.channel, null);
  });
}
