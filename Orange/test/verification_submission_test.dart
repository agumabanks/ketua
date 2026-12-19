import 'dart:async';
import 'dart:io';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:get/get.dart';
import 'package:ketua_ui/generated/l10n.dart';
import 'package:ketua_ui/model/verification.dart';
import 'package:ketua_ui/screen/verification_screen/verification_screen_view_model.dart';

void main() {
  tearDown(() => Get.reset());
  for (final networkFailure in [false, true]) {
    testWidgets(
        'failed verification submission preserves the form: networkFailure=$networkFailure',
        (tester) async {
      await S.load(const Locale('en'));
      final response = Completer<Verification>();
      final model =
          VerificationScreenViewModel(submitApplication: () => response.future);
      model.fullNameController.text = 'Test applicant';
      model.docFile = File('/tmp/document-fixture.jpg');
      model.selfieImage = File('/tmp/selfie-fixture.jpg');
      await tester.pumpWidget(GetMaterialApp(
          home: Scaffold(
              body: FilledButton(
                  onPressed: model.onSubmitBtnClick,
                  child: const Text('Submit documents')))));
      await tester.tap(find.text('Submit documents'));
      await tester.pump();
      expect(model.submitting, true);
      if (networkFailure) {
        response.completeError(const SocketException('Offline'));
      } else {
        response.complete(
            Verification(status: false, message: 'Choose valid images'));
      }
      await tester.pumpAndSettle();
      expect(model.submitting, false);
      expect(Get.isDialogOpen, false);
      expect(find.text('Submit documents'), findsOneWidget);
      expect(model.docFile?.path, '/tmp/document-fixture.jpg');
      expect(model.fullNameController.text, 'Test applicant');
      await tester.pump(const Duration(seconds: 4));
      await tester.pumpAndSettle();
    });
  }
}
