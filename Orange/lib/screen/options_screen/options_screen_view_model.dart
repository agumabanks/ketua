import 'dart:developer';

import 'package:firebase_auth/firebase_auth.dart';
import 'package:flutter/cupertino.dart';
import 'package:get/get.dart';
import 'package:ketua_ui/service/google_auth_service.dart';
import 'package:ketua_ui/api_provider/api_provider.dart';
import 'package:ketua_ui/common/common_fun.dart';
import 'package:ketua_ui/common/common_ui.dart';
import 'package:ketua_ui/common/confirmation_dialog.dart';
import 'package:ketua_ui/generated/l10n.dart';
import 'package:ketua_ui/model/setting_model.dart';
import 'package:ketua_ui/model/user/registration_user.dart';
import 'package:ketua_ui/screen/auth_screen/auth_screen.dart';
import 'package:ketua_ui/screen/languages_screen/languages_screen.dart';
import 'package:ketua_ui/screen/livestream_dashboard_screen/livestream_dashboard_screen.dart';
import 'package:ketua_ui/screen/verification_screen/verification_screen.dart';
import 'package:ketua_ui/screen/webview_screen/webview_screen.dart';
import 'package:ketua_ui/service/firebase_notification_manager.dart';
import 'package:ketua_ui/service/session_manager.dart';
import 'package:ketua_ui/utils/urls.dart';
import 'package:package_info_plus/package_info_plus.dart';
import 'package:stacked/stacked.dart';

class OptionalScreenViewModel extends BaseViewModel {
  bool isLoading = false;
  UserData? userData = SessionManager.instance.getUser();
  SettingData? settingData = SessionManager.instance.getSettings();
  Rx<PackageInfo?> packageInfo = Rx(null);

  void init() async {
    packageInfo.value = await PackageInfo.fromPlatform();

    log("${packageInfo.value?.version} ${packageInfo.value?.data} ${packageInfo.value?.appName} ${packageInfo.value?.buildNumber}");
  }

  void onLiveStreamTap() {
    CommonFun.isBloc(
      userData,
      onCompletion: () {
        Get.to(() => const LiveStreamDashBoard());
      },
    );
  }

  void onApplyForVerTap() {
    CommonFun.isBloc(
      userData,
      onCompletion: () {
        Get.to(() => const VerificationScreen(), arguments: userData)
            ?.then((value) {
          if (value != null) {
            userData?.isVerified = 1;
            notifyListeners();
            SessionManager.instance.setUser(userData);
          }
        });
      },
    );
  }

  final Set<String> _pendingSettings = {};

  void _toggleSetting({
    required String key,
    required int currentStatus,
    required void Function(int newStatus) updateLocalStatus,
    required Future<UserModel> Function(int newStatus) apiCall,
    void Function(int newStatus)? onSuccess,
  }) {
    CommonFun.isBloc(
      userData,
      onCompletion: () async {
        if (!_pendingSettings.add(key)) return;
        final newStatus = currentStatus == 0 ? 1 : 0;
        updateLocalStatus(newStatus);
        notifyListeners();

        try {
          final value =
              await apiCall(newStatus).timeout(const Duration(seconds: 20));
          if (value.status != true) throw StateError('Setting not saved');
          onSuccess?.call(newStatus);
          SessionManager.instance.setUser(value.data);
        } catch (_) {
          updateLocalStatus(currentStatus);
          CommonUI.snackBarWidget(
              'Unable to save this setting. Your previous choice is still active.');
        } finally {
          _pendingSettings.remove(key);
          notifyListeners();
        }
      },
    );
  }

  void onNotificationTap() {
    _toggleSetting(
      key: 'notifications',
      currentStatus: userData?.isNotification ?? 0,
      updateLocalStatus: (newStatus) => userData?.isNotification = newStatus,
      apiCall: (newStatus) => ApiProvider().onOffNotification(newStatus),
      onSuccess: (newStatus) {
        if (newStatus == 1) {
          FirebaseNotificationManager.shared.subscribeToTopic();
        } else {
          FirebaseNotificationManager.shared.unsubscribeToTopic();
        }
      },
    );
  }

  void onShowMeOnMapTap() {
    _toggleSetting(
      key: 'map',
      currentStatus: userData?.showOnMap ?? 0,
      updateLocalStatus: (newStatus) => userData?.showOnMap = newStatus,
      apiCall: (newStatus) => ApiProvider().onOffShowMeOnMap(newStatus),
    );
  }

  void onGoAnonymousTap() {
    _toggleSetting(
      key: 'anonymous',
      currentStatus: userData?.anonymous ?? 0,
      updateLocalStatus: (newStatus) => userData?.anonymous = newStatus,
      apiCall: (newStatus) => ApiProvider().onOffAnonymous(newStatus),
    );
  }

  void onNavigateWebViewScreen(int type) {
    Get.to(
      () => WebViewScreen(
          appBarTitle:
              type == 0 ? S.current.privacyPolicy : S.current.termsOfUse,
          url: type == 0 ? Urls.aPrivacyPolicy : Urls.aTermsOfUse),
    );
  }

  Future<void> onLogOutYesBtnClick() async {
    if (isLoading) return;
    isLoading = true;
    try {
      await ApiProvider().logoutUser().timeout(const Duration(seconds: 15));
    } catch (_) {
      /* Local sign-out still works when the network is unavailable. */
    }
    try {
      if (userData?.loginType == 1)
        await googleSignOut();
      else
        await FirebaseAuth.instance.signOut();
    } catch (_) {}
    await FirebaseNotificationManager.shared.releaseInstallation();
    await SessionManager.instance.clearSession();
    Get.offAll(() => const AuthScreen());
  }

  void onLogoutTap() async {
    Get.dialog(ConfirmationDialog(
      onTap: onLogOutYesBtnClick,
      description: S.current.logOutDis,
      textButton: '${S.current.logOut} ',
      dialogSize: 1.9,
      padding: const EdgeInsets.symmetric(horizontal: 40),
    ));
  }

  Future googleSignOut() async {
    await GoogleAuthService.instance.signOut();
    await FirebaseAuth.instance.signOut();
  }

  Future<void> onDeleteYesBtnClick() async {
    if (isLoading) return;
    isLoading = true;
    Get.back();
    CommonUI.lottieLoader();
    bool deleted = false;
    String message = 'Unable to delete your account. Please try again.';
    try {
      final result = await ApiProvider()
          .deleteAccount(userData?.id)
          .timeout(const Duration(seconds: 30));
      deleted = result.status == true;
      message = result.message ?? message;
    } catch (_) {
      // Do not clear the session until server deletion is confirmed.
    } finally {
      if (Get.isDialogOpen == true) Get.back();
      isLoading = false;
    }
    if (!deleted) {
      CommonUI.snackBarWidget(message);
      return;
    }
    await FirebaseNotificationManager.shared.releaseInstallation();
    // Legacy Firestore permissions must never strand a successfully deleted account.
    try {
      await FirebaseAuth.instance.currentUser
          ?.delete()
          .timeout(const Duration(seconds: 5));
    } catch (_) {}
    try {
      await FirebaseAuth.instance.signOut().timeout(const Duration(seconds: 5));
    } catch (_) {}
    try {
      await SessionManager.instance.clearSession();
    } finally {
      Get.offAll(() => const AuthScreen());
    }
    CommonUI.snackBarWidget(message);
  }

  void onDeleteAccountTap() {
    Get.dialog(ConfirmationDialog(
      onTap: onDeleteYesBtnClick,
      description: S.current.deleteDialogDis,
      dialogSize: 1.6,
      padding: const EdgeInsets.symmetric(horizontal: 40),
    ));
  }

  void navigateLanguage() {
    Get.to(() => const LanguagesScreen());
  }
}
