import 'package:ketua_ui/model/user/registration_user.dart';
import 'package:flutter_test/flutter_test.dart';
import 'dart:io';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:ketua_ui/api_provider/api_provider.dart';
import 'package:ketua_ui/model/search/filter_profile_model.dart';
import 'package:ketua_ui/service/session_manager.dart';
import 'package:ketua_ui/utils/const_res.dart';

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  setUp(() async {
    FlutterSecureStorage.setMockInitialValues({});
    await SessionManager.instance.setAuthToken('qa-session-token');
  });
  test('generic requests carry user auth only to KETUA origin', () async {
    final seen = <http.Request>[];
    final api = ApiProvider(client: MockClient((request) async {
      seen.add(request);
      return http.Response('{"status":true,"data":[]}', 200);
    }));
    await api.callPost(
        url: '${ConstRes.aBaseUrl}filteredProfiles', completion: (_) {});
    Object? blocked;
    await api.callPost(
        url: 'https://third-party.invalid/location',
        completion: (value) => blocked = value);
    expect(seen.first.headers['Authorization'], 'Bearer qa-session-token');
    expect(seen, hasLength(1),
        reason: 'Blocked hosts must never reach the HTTP client.');
    expect(blocked, containsPair('status', false));
    expect(
        api
            .headersForUrl('https://third-party.invalid/location')
            .containsKey('Authorization'),
        false);
    expect(
        api
            .headersForUrl('https://third-party.invalid/location')
            .containsKey('apikey'),
        false);
  });
  test(
      'failed generic request completes with an error instead of leaving a spinner',
      () async {
    final api = ApiProvider(
        client: MockClient((_) async => throw StateError('offline')));
    Object? result;
    await api.callPost(
        url: '${ConstRes.aBaseUrl}filteredProfiles',
        completion: (r) => result = r);
    expect(FilterProfileModel.fromJson(result).status, false);
    expect(
        FilterProfileModel.fromJson(
            {'status': false, 'message': 'Unauthenticated.'}).data,
        isEmpty);
  });
  test('profile requests use the guarded injected client and bearer token',
      () async {
    http.Request? seen;
    final api = ApiProvider(client: MockClient((request) async {
      seen = request;
      return http.Response(
          '{"status":false,"message":"Profile unavailable."}', 404);
    }));
    final profile = await api.getProfile(userID: 42);
    expect(profile.status, false);
    expect(seen?.headers['Authorization'], 'Bearer qa-session-token');
    expect(seen?.bodyFields['user_id'], '42');
  });
  test('chat media upload uses the guarded injected client', () async {
    final directory =
        await Directory.systemTemp.createTemp('ketua-upload-test');
    addTearDown(() => directory.delete(recursive: true));
    final image = File('${directory.path}/photo.jpg');
    await image.writeAsBytes([1, 2, 3]);
    http.Request? seen;
    final api = ApiProvider(client: MockClient((request) async {
      seen = request;
      return http.Response('{"status":true}', 200);
    }));
    final result =
        await api.chatSend(42, 'hello', messageType: 'image', media: image);
    expect(result['status'], true);
    expect(seen?.headers['Authorization'], 'Bearer qa-session-token');
    expect(seen?.body, contains('name="media"'));
  });
  test('a Star retry after a lost response keeps the same delivery key',
      () async {
    SessionManager.instance.setUser(UserData(id: 1, dob: '1990-01-01'));
    final keys = <String>[];
    final client = MockClient((request) async {
      keys.add(request.bodyFields['client_key']!);
      if (keys.length == 1) throw const SocketException('Lost Star response');
      return http.Response('{"status":true,"transaction_id":7}', 200);
    });
    await expectLater(ApiProvider(client: client).starProfile(2),
        throwsA(isA<SocketException>()));
    final result = await ApiProvider(client: client).starProfile(2);
    expect(result['status'], true);
    expect(keys[1], keys[0]);
  });
}
