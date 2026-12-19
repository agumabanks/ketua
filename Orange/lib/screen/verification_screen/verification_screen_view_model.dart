import 'package:ketua_ui/model/verification.dart';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:get/get.dart';
import 'package:image_picker/image_picker.dart';
import 'package:ketua_ui/api_provider/api_provider.dart';
import 'package:ketua_ui/common/common_ui.dart';
import 'package:ketua_ui/generated/l10n.dart';
import 'package:ketua_ui/model/user/registration_user.dart';
import 'package:stacked/stacked.dart';

class VerificationScreenViewModel extends BaseViewModel {
  final Future<Verification> Function()? submitApplication;
  VerificationScreenViewModel({this.submitApplication});
  void init() {
    userData = Get.arguments;
  }

  TextEditingController fullNameController = TextEditingController();
  UserData? userData;
  bool isDocumentType = false;
  bool isSelfie = false;
  bool showDropdown = false;
  String docType = S.current.drivingLicence;
  File? selfieImage;
  File? docFile;
  String? documentName;
  String? userIdentity;
  final ImagePicker picker = ImagePicker();

  void onDocTypeTap() {
    showDropdown = !showDropdown;
    notifyListeners();
  }

  void onDocChange(String? value) {
    docType = value ?? '';
    showDropdown = false;
    notifyListeners();
  }

  void onTakePhotoTap() async {
    final XFile? photo = await picker
        .pickImage(
            source: ImageSource.camera,
            preferredCameraDevice: CameraDevice.front)
        .onError((PlatformException error, stackTrace) {
      CommonUI.snackBarWidget(error.message ?? '');
      return null;
    });
    if (photo == null || photo.path.isEmpty) return;
    selfieImage = File(photo.path);
    notifyListeners();
  }

  void onDocumentTap() async {
    XFile? photo;

    photo = await picker
        .pickImage(source: ImageSource.gallery)
        .onError((PlatformException error, stackTrace) {
      CommonUI.snackBarWidget(error.message ?? '');
      return null;
    });

    if (photo == null || photo.path.isEmpty) return;
    docFile = File(photo.path);
    documentName = photo.name;
    notifyListeners();
  }

  bool submitting = false;
  Future<void> onSubmitBtnClick() async {
    if (submitting) return;
    if (fullNameController.text.trim().isEmpty) {
      return CommonUI.snackBar(message: S.current.pleaseEnterYourName);
    }

    if (docFile == null) {
      return CommonUI.snackBarWidget(S.current.pleaseSelectDocumentFile);
    }

    if (selfieImage == null) {
      return CommonUI.snackBarWidget(S.current.pleaseAddSelfiePhoto);
    }
    submitting = true;
    CommonUI.lottieLoader(isBarrierDismissible: false);
    bool accepted = false;
    String message =
        'Unable to submit verification. Your documents are kept. Please try again.';
    try {
      final result = await (submitApplication?.call() ??
              ApiProvider().applyForVerification(
                  selfieImage, docFile, fullNameController.text, docType))
          .timeout(const Duration(seconds: 30));
      accepted = result.status == true;
      message = result.message ?? message;
    } catch (_) {
      // Keep the application and files available for retry.
    } finally {
      submitting = false;
      if (Get.isDialogOpen == true) Get.back();
    }
    if (accepted) Get.back(result: 1);
    CommonUI.snackBarWidget(message);
  }
}
