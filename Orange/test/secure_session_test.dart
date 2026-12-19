import 'dart:convert';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:ketua_ui/model/user/registration_user.dart';
import 'package:ketua_ui/service/session_manager.dart';

void main() {
  setUp(() async {
    FlutterSecureStorage.setMockInitialValues({'authToken': 'test-token'});
    SessionManager.instance = SessionManager();
    await SessionManager.instance.storage.erase();
  });

  test(
      'existing plaintext profile migrates to secure storage without losing identity',
      () async {
    final session = SessionManager.instance;
    await session.storage.write(SessionKeys.user, {
      'id': 9,
      'dob': '1990-01-01',
      'identity': 'private-user',
      'lattitude': '0.3'
    });
    await session.initializeSecureSession();
    expect(session.getUserID(), 9);
    expect(session.storage.read(SessionKeys.user), isNull);
    final saved = await const FlutterSecureStorage().read(key: 'ketua_profile');
    expect(jsonDecode(saved!)['identity'], 'private-user');
  });

  test('a queued profile write cannot resurrect a cleared session', () async {
    final session = SessionManager.instance;
    await session.setAuthToken('test-token');
    session.setUser(UserData(id: 9, dob: '1990-01-01'));
    await session.clearSession();
    expect(session.getUserID(), 0);
    expect(session.isAuthenticated, false);
    expect(
        await const FlutterSecureStorage().read(key: 'ketua_profile'), isNull);
    expect(await const FlutterSecureStorage().read(key: SessionKeys.authToken),
        isNull);
  });
}
