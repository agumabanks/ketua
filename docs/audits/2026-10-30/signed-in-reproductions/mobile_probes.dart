import 'dart:async';
import 'dart:convert';
import 'package:flutter_test/flutter_test.dart';
import 'package:get/get.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:ketua_ui/screen/search_screen/search_screen_view_model.dart';
import 'package:ketua_ui/screen/explore_screen/explore_screen_view_model.dart';
import 'package:ketua_ui/screen/subscription_sheet/subscription_sheet_controller.dart';

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  tearDown(() => Get.reset());
  test('AUDIT reproduction: stale search response contaminates newer results', () async {
    final old = Completer<http.Response>();
    final fresh = Completer<http.Response>();
    var requests = 0;
    final client = MockClient((r) { requests++; return requests == 1 ? old.future : fresh.future; });
    await http.runWithClient(() async {
      final model = SearchScreenViewModel();
      model.searchController.text = 'Alice'; model.getSearchByUser();
      await Future<void>.delayed(const Duration(milliseconds: 350));
      model.searchController.text = 'Bob'; model.onSearchingUser('Bob');
      await Future<void>.delayed(const Duration(milliseconds: 350));
      fresh.complete(http.Response(jsonEncode({'status': true, 'data': [{'id':2,'fullname':'Bob'}]}),200));
      await Future<void>.delayed(Duration.zero);
      old.complete(http.Response(jsonEncode({'status': true, 'data': [{'id':1,'fullname':'Alice'}]}),200));
      await Future<void>.delayed(Duration.zero);
      expect(model.searchController.text,'Bob');
      expect(model.searchUsers.map((u)=>u.id),[2,1], reason:'Alice from the obsolete query was appended to Bob results.');
      model.dispose();
    }, () => client);
  });
  test('AUDIT reproduction: rejected discovery is treated as an empty deck', () async {
    Get.put(SubscriptionSheetController());
    final client=MockClient((r) async => http.Response(jsonEncode({'status':false,'message':'Complete your adult profile first.','data':[]}),403));
    await http.runWithClient(() async {
      final model=ExploreScreenViewModel();
      await model.exploreScreenApiCall();
      expect(model.combinedList,isEmpty);
      expect(model.isLoading,isFalse);
      expect(model.failedSwipeCount,0);
      model.dispose();
    },()=>client);
  });
}
