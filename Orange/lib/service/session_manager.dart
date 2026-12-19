import 'dart:convert';
import 'dart:async';
import 'package:flutter/foundation.dart';
import 'package:cloud_firestore/cloud_firestore.dart';
import 'package:get/get.dart';
import 'package:get_storage/get_storage.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:google_maps_flutter/google_maps_flutter.dart';
import 'package:ketua_ui/model/chat_and_live_stream/chat.dart';
import 'package:ketua_ui/model/setting_model.dart';
import 'package:ketua_ui/model/user/registration_user.dart';
import 'package:ketua_ui/utils/firebase_res.dart';

class SessionManager {
  static var instance = SessionManager();
  var storage = GetStorage('KETUA');
  final _secure = const FlutterSecureStorage();
  String? _authToken;
  UserData? _user;
  Future<void> _profileWrites = Future.value();
  static const _profileKey = 'ketua_profile';
  final activeTab = ValueNotifier<int>(-1);

  Future<void> initializeSecureSession() async {
    _user = null;
    try {
      _authToken = await _secure.read(key: SessionKeys.authToken);
      final saved = await _secure.read(key: _profileKey);
      final legacy = storage.read(SessionKeys.user);
      if (saved != null) {
        _user = UserData.fromJson(jsonDecode(saved));
      } else if (legacy is Map) {
        _user = UserData.fromJson(Map<String, dynamic>.from(legacy));
        await _secure.write(
            key: _profileKey, value: jsonEncode(_user!.toJson()));
      }
      await storage.remove(SessionKeys.user);
    } catch (_) {
      _authToken = null;
      _user = null;
    }
    await storage.remove(SessionKeys.user);
    await storage.remove(SessionKeys.authToken);
    await storage.remove(SessionKeys.password);
  }

  var conversationId = '';
  RxInt notifyCount = 0.obs;
  RxInt isModerator = 0.obs;

  void setUser(UserData? user) {
    if (user == null) return;
    _user = UserData.fromJson(user.toJson());
    final encoded = jsonEncode(_user!.toJson());
    // Serialize writes so a slow save cannot resurrect a signed-out account.
    _profileWrites = _profileWrites.then((_) async {
      await _secure.write(key: _profileKey, value: encoded);
      await storage.remove(SessionKeys.user);
    }).catchError((Object _) {});
  }

  UserData? getUser() {
    return _user == null ? null : UserData.fromJson(_user!.toJson());
  }

  int getUserID() {
    return (getUser()?.id ?? 0).toInt();
  }

  // K01/K09: per-user bearer token issued by /api/auth/register|login.
  Future<void> setAuthToken(String? token) async {
    if (token == null || token.isEmpty) {
      _authToken = null;
      await _secure.delete(key: SessionKeys.authToken);
    } else {
      await _secure.write(key: SessionKeys.authToken, value: token);
      _authToken = token;
    }
  }

  String? getAuthToken() {
    final t = _authToken;
    return (t is String && t.isNotEmpty) ? t : null;
  }

  bool get isAuthenticated => getAuthToken() != null;

  Future<Map<String, dynamic>?> readSnapshot(String name) async {
    final owner = getUserID();
    if (owner == 0 || !isAuthenticated) return null;
    try {
      final raw = await _secure.read(key: 'ketua_cache_${owner}_$name');
      if (raw == null || owner != getUserID() || !isAuthenticated) return null;
      final entry = jsonDecode(raw) as Map<String, dynamic>;
      if (DateTime.now().millisecondsSinceEpoch - (entry['at'] as int) >
          86400000) return null;
      return Map<String, dynamic>.from(entry['data']);
    } catch (_) {
      return null;
    }
  }

  Future<void> writeSnapshot(String name, Map<String, dynamic> data) async {
    final owner = getUserID();
    if (owner == 0 || !isAuthenticated) return;
    try {
      final value = jsonEncode(
          {'at': DateTime.now().millisecondsSinceEpoch, 'data': data});
      if (value.length > 200000) return;
      final keys = (await _secure.readAll())
          .keys
          .where((k) => k.startsWith('ketua_cache_'))
          .toList();
      if (keys.length >= 16)
        for (final key in keys.take(keys.length - 15))
          await _secure.delete(key: key);
      if (owner != getUserID() || !isAuthenticated) return;
      await _secure.write(key: 'ketua_cache_${owner}_$name', value: value);
      if (owner != getUserID() || !isAuthenticated)
        await _secure.delete(key: 'ketua_cache_${owner}_$name');
    } catch (_) {/* A cache failure must not fail the actual action. */}
  }

  Future<void> clearSnapshots() async {
    for (final key in (await _secure.readAll())
        .keys
        .where((k) => k.startsWith('ketua_cache_'))
        .toList()) await _secure.delete(key: key);
  }

  Future<void> clearSession() async {
    _user = null;
    _authToken = null;
    await _profileWrites;
    // Clear all local identity even if a platform storage call fails.
    try {
      await _secure.delete(key: SessionKeys.authToken);
    } catch (_) {}
    try {
      await _secure.delete(key: _profileKey);
    } catch (_) {}
    try {
      await clearSnapshots();
    } catch (_) {}
    try {
      await storage.remove(SessionKeys.user);
    } catch (_) {}
    try {
      await storage.remove(SessionKeys.authToken);
    } catch (_) {}
    try {
      await storage.remove(SessionKeys.isLogin);
    } catch (_) {}
    try {
      await storage.remove(SessionKeys.password);
    } catch (_) {}
    try {
      await storage.remove(SessionKeys.latLng);
    } catch (_) {}
  }

  void setSettings(SettingData? settings) {
    if (settings == null) return;
    storage.write(SessionKeys.setting, settings.toJson());
  }

  SettingData? getSettings() {
    var data = storage.read(SessionKeys.setting);
    if (data is Map<String, dynamic>) {
      return SettingData.fromJson(data);
    } else if (data is SettingData) {
      return data;
    }
    return null;
  }

  bool getBool({required String key}) {
    return storage.read(key) ?? false;
  }

  void setBool({required String key, required bool value}) {
    storage.write(key, value);
  }

  void setInt({required String key, required int value}) {
    storage.write(key, value);
  }

  int getInt({required String key}) {
    return storage.read(key) ?? 0;
  }

  void setString({required String key, required String value}) {
    storage.write(key, value);
  }

  String? getString({required String key}) {
    return storage.read(key);
  }

  void setLatLng({required LatLng value}) {
    storage.write(SessionKeys.latLng, value);
  }

  LatLng? getLatLng() {
    return storage.read(SessionKeys.latLng);
  }

  bool get isDating {
    return getSettings()?.appdata?.isDating == 1;
  }

  void updateFirebase() async {
    FirebaseFirestore db = FirebaseFirestore.instance;
    UserData? registrationUserData = getUser();
    if (registrationUserData == null) return;

    db
        .collection(FirebaseRes.userChatList)
        .doc('${registrationUserData.id}')
        .collection(FirebaseRes.userList)
        .withConverter(
          fromFirestore: Conversation.fromFirestore,
          toFirestore: (Conversation value, options) {
            return value.toFirestore();
          },
        )
        .get()
        .then((value) {
      for (var element in value.docs) {
        db
            .collection(FirebaseRes.userChatList)
            .doc("${element.data().user?.userid}")
            .collection(FirebaseRes.userList)
            .doc('${registrationUserData.id}')
            .withConverter(
              fromFirestore: Conversation.fromFirestore,
              toFirestore: (Conversation value, options) => value.toFirestore(),
            )
            .get()
            .then((value) {
          ChatUser? user = value.data()?.user;
          user?.username = registrationUserData.fullname ?? '';
          user?.age = registrationUserData.age.toString();
          user?.image = registrationUserData.profileImage;
          user?.city = registrationUserData.address;
          db
              .collection(FirebaseRes.userChatList)
              .doc('${element.data().user?.userid}')
              .collection(FirebaseRes.userList)
              .doc('${registrationUserData.id}')
              .update({FirebaseRes.user: user?.toJson()});
        });
      }
    });
  }

  void clear() {
    unawaited(clearSession());
    storage.erase();
  }

  void clearSomeKey() {
    unawaited(clearSession());
    storage.remove(SessionKeys.isLogin);
    storage.remove(SessionKeys.user);
    storage.remove(SessionKeys.authToken);
    storage.remove(SessionKeys.password);
  }
}

class SessionKeys {
  static const isLogin = "login";
  static const setting = "setting";
  static const user = "user";
  static const authToken = "authToken";
  static const suggestPhotoTap = "suggest_photo_tap";
  static const suggestSwipe = 'suggest_swipe';
  static const String languageCode = 'languageCode';
  static const String password = 'password';
  static const String latLng = 'lat_lng';
  static const String isMessageDialog = 'is_message_dialog';
  static const String liveStream = 'liveStream';
  static const String isDialogDialog = 'is_dialog_show';
  static const String eULA = 'EULA';
  static const String hasOpenedLocationSheet = 'has_opened_location_sheet';
}
