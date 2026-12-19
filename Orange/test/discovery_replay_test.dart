import 'dart:convert';
import 'package:flutter_card_swiper/flutter_card_swiper.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:get/get.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:ketua_ui/model/user/registration_user.dart';
import 'package:ketua_ui/screen/explore_screen/explore_screen_view_model.dart';
import 'package:ketua_ui/screen/subscription_sheet/subscription_sheet_controller.dart';
import 'package:ketua_ui/service/session_manager.dart';

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  setUp(() async {
    Get.put(SubscriptionSheetController());
    FlutterSecureStorage.setMockInitialValues({});
    SessionManager.instance = SessionManager();
    await SessionManager.instance.setAuthToken('test-token');
    SessionManager.instance.setUser(UserData(id: 1));
  });
  tearDown(() => Get.reset());

  test('replay is voluntary, scoped to a revision and drops stale exclusions',
      () async {
    var revision = 1;
    final calls = <Map<String, String>>[];
    final client = MockClient((req) async {
      if (req.method != 'POST') return http.Response('{"status":false}', 200);
      calls.add(req.bodyFields);
      return http.Response(
          jsonEncode({
            'status': true,
            'discovery_revision': revision,
            'replay_available': true,
            'data': [
              if (req.bodyFields['discovery_revision'] == '2') {'id': 2}
            ],
          }),
          200);
    });
    await http.runWithClient(() async {
      final model = ExploreScreenViewModel();
      await model.exploreScreenApiCall();
      model.dismissReplay();
      expect(model.canReplay, false);
      model.combinedList = [UserData(id: 2)];
      revision = 2;
      await model.exploreScreenApiCall();
      await Future<void>.delayed(Duration.zero);
      expect(model.canReplay, true);
      expect(model.combinedList, isEmpty);
      expect(calls.last, isNot(contains('exclude_ids')));
      expect(calls.last, isNot(contains('discovery_replay')));
      model.replayPassedProfiles();
      await Future<void>.delayed(Duration.zero);
      expect(calls.last['discovery_replay'], '1');
      expect(calls.last['discovery_revision'], '2');
      expect(model.combinedList.single.id, 2);
      expect(model.canReplay, false);
      model.dispose();
    }, () => client);
  });
  test('failed swipes stay excluded when replay is enabled', () async {
    final calls = <Map<String, String>>[];
    await http.runWithClient(() async {
      final model =
          ExploreScreenViewModel(saveSwipe: (_, __) async => {'status': false});
      model.combinedList = List.generate(15, (i) => UserData(id: i + 2));
      await model.onSwipe(0, 1, CardSwiperDirection.left);
      await Future<void>.delayed(Duration.zero);
      await model.exploreScreenApiCall();
      await Future<void>.delayed(Duration.zero);
      model.replayPassedProfiles();
      await Future<void>.delayed(Duration.zero);
      expect(model.failedSwipeCount, 1);
      expect(calls.last['exclude_ids'], '2');
      expect(model.combinedList, isEmpty);
      model.dispose();
    },
        () => MockClient((req) async {
              if (req.method == 'POST') calls.add(req.bodyFields);
              return http.Response(
                  '{"status":true,"discovery_revision":1,"replay_available":true,"data":[{"id":2}]}',
                  200);
            }));
  });
}
