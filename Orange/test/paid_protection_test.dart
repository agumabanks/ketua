import 'dart:io';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:ketua_ui/common/protected_content.dart';
import 'package:ketua_ui/screen/commerce/paid_media_viewer.dart';
import 'package:ketua_ui/service/screen_privacy.dart';

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  testWidgets(
      'paid playback requires capture blocking and hides in the background',
      (tester) async {
    TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger
        .setMockMethodCallHandler(ScreenPrivacy.channel,
            (call) async => {'can_block_capture': false});
    await tester.runAsync(() => ScreenPrivacy.instance.initialize());
    await tester.pumpWidget(const MaterialApp(
        home: ProtectedContent(
            requireCaptureBlocking: true, child: Text('PAID SECRET'))));
    await tester
        .runAsync(() => Future<void>.delayed(const Duration(milliseconds: 30)));
    await tester.pump();
    expect(find.text('PAID SECRET'), findsNothing);
    expect(find.text('Could not turn on screen protection.'), findsOneWidget);
    await tester.pumpWidget(const SizedBox());
    await tester.pump(const Duration(milliseconds: 200));

    TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger
        .setMockMethodCallHandler(
            ScreenPrivacy.channel, (call) async => {'can_block_capture': true});
    await tester.runAsync(() => ScreenPrivacy.instance.initialize());
    await tester.pumpWidget(MaterialApp(
        home: PaidMediaViewer(
            file: File('/nonexistent-test-image'),
            contentId: 1,
            ownerId: 1,
            title: 'Private art',
            mime: 'image/png',
            accessMark: 'A1B2C3D4E5F6')));
    await tester
        .runAsync(() => Future<void>.delayed(const Duration(milliseconds: 30)));
    await tester.pump();
    await tester
        .runAsync(() => Future<void>.delayed(const Duration(milliseconds: 30)));
    await tester.pump();
    expect(find.text('KETUA · A1B2C3D4E5F6'), findsOneWidget);
    tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.inactive);
    await tester.pump();
    expect(find.text('KETUA · A1B2C3D4E5F6'), findsNothing);
    await tester.pumpWidget(const SizedBox());
    await tester.pump(const Duration(milliseconds: 200));
    TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger
        .setMockMethodCallHandler(ScreenPrivacy.channel, null);
  });
}
