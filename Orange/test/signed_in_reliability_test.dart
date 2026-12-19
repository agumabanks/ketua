import 'dart:async';
import 'package:ketua_ui/screen/profile_screen/provider_services_screen.dart';
import 'package:ketua_ui/service/message_sync_batch.dart';
import 'dart:convert';
import 'dart:io';
import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:get/get.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:image_picker/image_picker.dart';
import 'package:ketua_ui/api_provider/api_provider.dart';
import 'package:ketua_ui/generated/l10n.dart';
import 'package:ketua_ui/model/user/registration_user.dart';
import 'package:ketua_ui/screen/search_screen/search_screen_view_model.dart';
import 'package:ketua_ui/screen/explore_screen/explore_screen_view_model.dart';
import 'package:ketua_ui/screen/subscription_sheet/subscription_sheet_controller.dart';
import 'package:ketua_ui/screen/commerce/commerce_api.dart';
import 'package:ketua_ui/screen/message_screen/server_chat_screen.dart';
import 'package:ketua_ui/service/session_manager.dart';
import 'package:ketua_ui/screen/like_profiles_screen/incoming_likes_screen.dart';
import 'package:ketua_ui/screen/preference_screen/preference_screen_view_model.dart';

class PhotoRetryApi extends ApiProvider {
  final keys = <String?>[];
  bool fail = true;
  @override
  Future<Map<String, dynamic>> chatMessages(String id,
          {int? beforeId,
          int count = 50,
          List<int> knownIds = const []}) async =>
      {'status': true, 'data': [], 'can_send': true};
  @override
  Future<Map<String, dynamic>> chatSend(int receiverId, String? body,
      {String messageType = 'text',
      bool viewOnce = false,
      File? media,
      String? clientKey,
      int? replyToId}) async {
    keys.add(clientKey);
    if (media == null || !media.existsSync())
      throw StateError('Missing retry file');
    if (fail) throw const SocketException('Lost response');
    return {'status': true, 'conversation_id': '1_2'};
  }
}

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  setUp(() async {
    FlutterSecureStorage.setMockInitialValues({});
    SessionManager.instance = SessionManager();
    await SessionManager.instance.storage.erase();
    await SessionManager.instance.setAuthToken('test-token');
    SessionManager.instance.setUser(UserData(id: 1, dob: '1990-01-01'));
  });
  tearDown(() => Get.reset());
  test('a stale search response cannot contaminate the current query',
      () async {
    final old = Completer<http.Response>(), fresh = Completer<http.Response>();
    var calls = 0;
    final client = MockClient((r) => ++calls == 1 ? old.future : fresh.future);
    await http.runWithClient(() async {
      final model = SearchScreenViewModel();
      model.searchController.text = 'Alice';
      model.getSearchByUser();
      await Future<void>.delayed(const Duration(milliseconds: 350));
      model.searchController.text = 'Bob';
      model.onSearchingUser('Bob');
      await Future<void>.delayed(const Duration(milliseconds: 350));
      fresh.complete(http.Response(
          jsonEncode({
            'status': true,
            'data': [
              {'id': 2, 'fullname': 'Bob'}
            ]
          }),
          200));
      await Future<void>.delayed(Duration.zero);
      old.complete(http.Response(
          jsonEncode({
            'status': true,
            'data': [
              {'id': 3, 'fullname': 'Alice'}
            ]
          }),
          200));
      await Future<void>.delayed(Duration.zero);
      expect(model.searchUsers.map((u) => u.fullname), ['Bob']);
      expect(model.isLoading, false);
      model.dispose();
    }, () => client);
  });
  test('search transport failure ends loading and preserves the query',
      () async {
    await http.runWithClient(() async {
      final model = SearchScreenViewModel();
      model.searchController.text = 'Bob';
      model.getSearchByUser();
      await Future<void>.delayed(const Duration(milliseconds: 400));
      expect(model.searchController.text, 'Bob');
      expect(model.isLoading, false);
      expect(model.searchError, isNotNull);
      model.dispose();
    }, () => MockClient((_) async => throw const SocketException('Offline')));
  });
  test('discovery rejection exposes recovery rather than a silent empty deck',
      () async {
    Get.put(SubscriptionSheetController());
    await http.runWithClient(() async {
      final model = ExploreScreenViewModel();
      await model.exploreScreenApiCall();
      expect(model.discoveryError, isNotNull);
      expect(model.isLoading, false);
      expect(model.combinedList, isEmpty);
      model.dispose();
    },
        () => MockClient((_) async => http.Response(
            jsonEncode(
                {'status': false, 'message': 'Complete profile', 'data': []}),
            403)));
  });
  test(
      'submission retries reuse identity but edited details get a new identity',
      () {
    final identity = SubmissionIdentity();
    final first = identity.forPayload({'title': 'A', 'capacity': 2});
    expect(identity.forPayload({'title': 'A', 'capacity': 2}), first);
    expect(identity.forPayload({'title': 'A', 'capacity': 3}), isNot(first));
  });
  test('legacy zero distance preference is clamped to a valid minimum', () {
    SessionManager.instance.setUser(UserData(id: 1, distancePreference: 0));
    final model = PreferenceScreenViewModel();
    model.getLocalData();
    expect(model.selectedDistance, 1);
    model.dispose();
  });
  test('deletion sync rotates across loaded history without dropping pages',
      () {
    final batch = MessageSyncBatch();
    final ids = List.generate(1200, (i) => i + 1);
    final a = batch.next(ids), b = batch.next(ids), c = batch.next(ids);
    expect(a.length, 500);
    expect(b.length, 500);
    expect(c.length, 200);
    expect({...a, ...b, ...c}.length, 1200);
    expect(batch.next(ids), a);
    expect(batch.next([]), isEmpty);
  });
  testWidgets(
      'editing an existing event preserves its currency and request identity',
      (tester) async {
    Map<String, dynamic>? sent;
    final event = {
      'id': 9,
      'title': 'Workshop',
      'description': 'A full workshop',
      'venue': 'Kampala',
      'category': 'event',
      'currency_code': 'USD',
      'amount_minor': 3000,
      'capacity': 20,
      'starts_at':
          DateTime.now().toUtc().add(const Duration(days: 3)).toIso8601String(),
      'ends_at':
          DateTime.now().toUtc().add(const Duration(days: 4)).toIso8601String()
    };
    await tester.pumpWidget(MaterialApp(
        home: Builder(
            builder: (context) => Scaffold(
                body: TextButton(
                    onPressed: () => Navigator.push(
                        context,
                        MaterialPageRoute<bool>(
                            builder: (_) => ProviderEventForm(
                                event: event,
                                sender: (body) async {
                                  sent = body;
                                  return {'status': true};
                                }))),
                    child: const Text('Open editor'))))));
    await tester.tap(find.text('Open editor'));
    await tester.pumpAndSettle();
    final submit = find.text('Submit for review');
    await tester.scrollUntilVisible(submit, 250,
        scrollable: find.byType(Scrollable).first);
    await tester.tap(submit);
    await tester.pumpAndSettle();
    expect(sent?['id'], 9);
    expect(sent?['currency_code'], 'USD');
    expect(sent?['amount_minor'], '3000');
    expect(sent?['request_key'], isNotEmpty);
    expect(find.text('Open editor'), findsOneWidget);
  });
  testWidgets('returning to Likes refreshes the retained list', (tester) async {
    await S.load(const Locale('en'));
    var calls = 0;
    SessionManager.instance.activeTab.value = 0;
    await tester.pumpWidget(GetMaterialApp(
        home: Scaffold(body: IncomingLikesScreen(loader: (sort, page) async {
      calls++;
      return {'status': true, 'data': [], 'count': 0, 'unlocked': false};
    }))));
    await tester.pumpAndSettle();
    expect(calls, 1);
    SessionManager.instance.activeTab.value = 2;
    await tester.pumpAndSettle();
    expect(calls, 2);
    await tester.pumpWidget(const SizedBox());
  });
  testWidgets('failed photo upload retains file and key until confirmed retry',
      (tester) async {
    await S.load(const Locale('en'));
    final directory = Directory.systemTemp.createTempSync('ketua-photo-retry-');
    final photo = File('${directory.path}/photo.jpg');
    photo.writeAsBytesSync(
        File('assets/images/ketua_auth_1.jpg').readAsBytesSync());
    final api = PhotoRetryApi();
    var picks = 0;
    await tester.pumpWidget(GetMaterialApp(
        home: ServerChatScreen(
            receiverId: 2,
            name: 'Fixture',
            api: api,
            pickedPhotosAreTemporary: true,
            photoPicker: () async {
              picks++;
              return XFile(photo.path);
            })));
    await tester.pumpAndSettle();
    Future<void> send() async {
      await tester.tap(find.byTooltip('Attachments'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Gallery'));
      await tester.pumpAndSettle();
      await tester.tap(find.widgetWithText(FilledButton, 'Send'));
      await tester.pumpAndSettle();
    }

    await send();
    expect(photo.existsSync(), true);
    expect(api.keys.length, 1);
    await tester.pump(const Duration(seconds: 5));
    await tester.pumpAndSettle();
    api.fail = false;
    await send();
    expect(api.keys.length, 2);
    expect(api.keys[1], api.keys[0]);
    expect(picks, 1);
    expect(photo.existsSync(), false);
    await tester.pumpWidget(const SizedBox());
    directory.deleteSync(recursive: true);
  });
}
