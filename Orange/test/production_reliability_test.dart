import 'package:ketua_ui/screen/find_match_profile/find_match_profile_view_model.dart';
import 'dart:async';
import 'dart:io';
import 'dart:convert';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:flutter_card_swiper/flutter_card_swiper.dart';
import 'package:get/get.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:ketua_ui/model/user/registration_user.dart';
import 'package:ketua_ui/service/session_manager.dart';
import 'package:ketua_ui/service/pending_operation_store.dart';
import 'package:ketua_ui/service/private_media_store.dart';
import 'package:ketua_ui/screen/commerce/commerce_api.dart';
import 'package:ketua_ui/screen/explore_screen/explore_screen_view_model.dart';
import 'package:ketua_ui/screen/subscription_sheet/subscription_sheet_controller.dart';
import 'package:ketua_ui/utils/const_res.dart';

void main() {
  setUp(() async {
    FlutterSecureStorage.setMockInitialValues({});
    SessionManager.instance = SessionManager();
    await SessionManager.instance.setAuthToken('fixture-token');
    SessionManager.instance.setUser(UserData(id: 1, dob: '1990-01-01'));
  });
  tearDown(() => Get.reset());

  test(
      'unconfirmed purchases survive store recreation and stay isolated per account',
      () async {
    final first = await PendingOperationStore()
        .acquire('purchase', {'item': 7, 'amount': 100});
    final restored = await PendingOperationStore()
        .acquire('purchase', {'amount': 100, 'item': 7});
    expect(restored.key, first.key);
    final changed = await PendingOperationStore()
        .acquire('purchase', {'amount': 200, 'item': 7});
    expect(changed.key, isNot(first.key));
    SessionManager.instance.setUser(UserData(id: 2));
    final other = await PendingOperationStore()
        .acquire('purchase', {'amount': 100, 'item': 7});
    expect(other.key, isNot(first.key));
    SessionManager.instance.setUser(UserData(id: 1));
    await PendingOperationStore().complete(first);
    final next = await PendingOperationStore()
        .acquire('purchase', {'item': 7, 'amount': 100});
    expect(next.key, isNot(first.key));
  });

  test(
      'a lost purchase response reuses its key even when the caller recreates it',
      () async {
    final keys = <String>[];
    final client = MockClient((request) async {
      keys.add(jsonDecode(request.body)['idempotency_key']);
      if (keys.length == 1) throw const SocketException('Lost confirmation');
      return http.Response('{"status":true}', 200);
    });
    await http.runWithClient(() async {
      final body = {
        'kind': 'pack',
        'item_id': '9',
        'currency_code': 'UGX',
        'expected_amount_minor': 1000
      };
      await expectLater(
          commerceRequest('commerce/purchase',
              body: {...body, 'idempotency_key': 'old-screen-key'}),
          throwsA(isA<SocketException>()));
      await commerceRequest('commerce/purchase',
          body: {...body, 'idempotency_key': 'new-screen-key'});
      await commerceRequest('commerce/purchase', body: body);
      expect(keys[1], keys[0]);
      expect(keys[2], isNot(keys[0]));
    }, () => client);
  });

  test('streamed private downloads stop at the limit and delete partial files',
      () async {
    final dir = await Directory.systemTemp.createTemp('private-media-test-');
    addTearDown(() => dir.delete(recursive: true));
    var consumed = 0;
    final client =
        MockClient.streaming((request, body) async => http.StreamedResponse(
            Stream<List<int>>.fromIterable([
              [1, 2, 3],
              [4, 5, 6],
              [7, 8, 9]
            ]).map((c) {
              consumed++;
              return c;
            }),
            200));
    await expectLater(
        PrivateMediaStore.download(
            Uri.parse('${ConstRes.aBaseUrl}premium/content/1/media'), {},
            client: client, directory: dir, maxBytes: 5),
        throwsStateError);
    expect(consumed, 2);
    expect(await dir.list().toList(), isEmpty);
  });

  test(
      'startup cleanup removes interrupted private media and preserves other files',
      () async {
    final dir = await Directory.systemTemp.createTemp('private-cleanup-test-');
    addTearDown(() => dir.delete(recursive: true));
    await File('${dir.path}/ketua_private_interrupted.media').writeAsBytes([1]);
    await File('${dir.path}/other-file').writeAsBytes([2]);
    await PrivateMediaStore.cleanup(directory: dir);
    expect(await File('${dir.path}/ketua_private_interrupted.media').exists(),
        false);
    expect(await File('${dir.path}/other-file').exists(), true);
  });

  test('a rejected swipe at the in-flight cap does not consume an allowance',
      () async {
    Get.put(SubscriptionSheetController());
    final response = Completer<Map<String, dynamic>>();
    final model = ExploreScreenViewModel(
        initialLikesRemaining: 10, saveSwipe: (id, like) => response.future);
    model.combinedList = List.generate(20, (i) => UserData(id: i + 2));
    for (var i = 0; i < 8; i++)
      expect(await model.onSwipe(i, i + 1, CardSwiperDirection.right), true);
    expect(model.likesRemaining, 2);
    expect(await model.onSwipe(8, 9, CardSwiperDirection.right), false);
    expect(model.likesRemaining, 2);
    response.complete({'status': false, 'message': 'Profile unavailable'});
    await Future<void>.delayed(Duration.zero);
    expect(model.likesRemaining, 10);
    model.dispose();
  });
  test('a filter change cannot be overwritten by an older distance response',
      () async {
    final old = Completer<http.Response>(), fresh = Completer<http.Response>();
    var calls = 0;
    final client = MockClient((_) => ++calls == 1 ? old.future : fresh.future);
    await http.runWithClient(() async {
      final model = FindMatchProfileViewModel();
      model.filteredProfilesApi(reset: true);
      model.selectedDistance = 50;
      model.filteredProfilesApi(reset: true);
      fresh.complete(http.Response('{"status":true,"data":[{"id":3}]}', 200));
      await Future<void>.delayed(Duration.zero);
      old.complete(http.Response('{"status":true,"data":[{"id":2}]}', 200));
      await Future<void>.delayed(Duration.zero);
      expect(model.filterUsers.map((u) => u.id), [3]);
      model.dispose();
    }, () => client);
  });
}
