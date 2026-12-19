import 'dart:async';
import 'package:ketua_ui/api_provider/api_provider.dart';
import 'package:ketua_ui/model/setting_model.dart';
import 'package:ketua_ui/service/bootstrap_data.dart';
import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:get/get.dart';
import 'package:ketua_ui/common/ketua_navigation.dart';
import 'package:ketua_ui/model/user/registration_user.dart';
import 'package:ketua_ui/model/notification/user_notification_model.dart';
import 'package:ketua_ui/screen/explore_screen/explore_hub.dart';
import 'package:ketua_ui/screen/like_profiles_screen/incoming_likes_screen.dart';
import 'package:ketua_ui/screen/message_screen/server_chat_screen.dart';
import 'package:ketua_ui/screen/notification_screen/widgets/personal_notification.dart';
import 'package:ketua_ui/screen/profile_screen/provider_services_screen.dart';
import 'package:ketua_ui/screen/self_hosted_live/live_rooms_screen.dart';
import 'package:ketua_ui/service/page_data_cache.dart';
import 'package:ketua_ui/service/session_manager.dart';
import 'package:ketua_ui/utils/ketua_theme.dart';

class BootstrapProbe extends ApiProvider {
  final settings = Completer<SettingModel>();
  final profile = Completer<UserModel>();
  int settingsCalls = 0, profileCalls = 0;
  @override
  Future<SettingModel> getSettingData() {
    settingsCalls++;
    return settings.future;
  }

  @override
  Future<UserModel> fetchMyUserProfile() {
    profileCalls++;
    return profile.future;
  }
}

final inbox = <String, dynamic>{
  'status': true,
  'matches': <Map<String, dynamic>>[],
  'conversations': [
    {
      'conversation_id': '1_2',
      'other_user': {'id': 2, 'fullname': 'Avery'},
      'last_message': 'See you tonight',
      'last_message_at': '2026-11-03T09:00:00Z',
      'unread_count': 2
    },
    {
      'conversation_id': '1_3',
      'other_user': {'id': 3, 'fullname': 'Maya'},
      'last_message': 'That sounds good',
      'last_message_at': '2026-11-03T08:00:00Z',
      'unread_count': 0
    },
  ]
};

void main() {
  setUp(() async {
    FlutterSecureStorage.setMockInitialValues({});
    SessionManager.instance = SessionManager();
    await SessionManager.instance.setAuthToken('preview-session');
    SessionManager.instance.setUser(UserData(id: 1, dob: '1990-01-01'));
  });
  tearDown(() => Get.reset());
  Future<void> show(WidgetTester tester, Widget page,
      {double scale = 1}) async {
    tester.view.physicalSize = const Size(320, 760);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    await tester.pumpWidget(GetMaterialApp(
        theme: KetuaTheme.dark,
        builder: (context, child) => MediaQuery(
            data: MediaQuery.of(context)
                .copyWith(textScaler: TextScaler.linear(scale)),
            child: child!),
        home: Scaffold(body: page)));
    await tester.pumpAndSettle();
  }

  test('startup requests settings and signed-in profile concurrently',
      () async {
    final api = BootstrapProbe();
    final loading = BootstrapData.load(api, signedIn: true);
    expect(api.settingsCalls, 1);
    expect(api.profileCalls, 1);
    api.settings.complete(SettingModel(status: true));
    api.profile.complete(UserModel(status: true, data: UserData(id: 1)));
    final data = await loading;
    expect(data.profile?.data?.id, 1);
    final signedOut = BootstrapProbe();
    final publicLoading = BootstrapData.load(signedOut, signedIn: false);
    signedOut.settings.complete(SettingModel(status: true));
    expect((await publicLoading).profile, isNull);
    expect(signedOut.profileCalls, 0);
  });

  test('metadata preloading shares requests and isolates sessions', () async {
    final cache = PageDataCache();
    var requests = 0;
    final done = Completer<Map<String, dynamic>>();
    Future<Map<String, dynamic>> fetch() {
      requests++;
      return done.future;
    }

    final first = cache.load('inbox', fetch);
    final second = cache.load('inbox', fetch);
    done.complete({'status': true, 'conversations': []});
    await Future.wait([first, second]);
    expect(requests, 1);
    await cache.load('inbox', fetch);
    expect(requests, 1);
    SessionManager.instance.setUser(UserData(id: 2));
    expect(cache.peek('inbox'), isNull);
    expect(() => cache.peek('likes'), throwsArgumentError);
  });

  testWidgets('inbox search and unread filter work without layout overflow',
      (tester) async {
    await show(tester, ServerMessagesScreen(loader: () async => inbox));
    expect(find.text('Avery'), findsOneWidget);
    expect(find.byWidgetPredicate((w) => w is Text && w.data == 'Maya'),
        findsOneWidget);
    await tester.tap(find.text('Unread'));
    await tester.pumpAndSettle();
    expect(find.byWidgetPredicate((w) => w is Text && w.data == 'Maya'),
        findsNothing);
    expect(find.text('Avery'), findsOneWidget);
    await tester.tap(find.text('Show all'));
    await tester.pumpAndSettle();
    await tester.enterText(find.byType(TextField), 'Maya');
    await tester.pumpAndSettle();
    expect(find.text('Avery'), findsNothing);
    expect(find.byWidgetPredicate((w) => w is Text && w.data == 'Maya'),
        findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets(
      'locked likes never paint identities even if a payload contains one',
      (tester) async {
    await show(
        tester,
        IncomingLikesScreen(
            loader: (_, __) async => {
                  'status': true,
                  'count': 4,
                  'unlocked': false,
                  'preview_count': 2,
                  'data': [
                    {'id': 2, 'fullname': 'Hidden Liker'}
                  ]
                }));
    expect(find.text('Hidden Liker'), findsNothing);
    expect(find.text('Unlock Likes with Gold'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('likes hide paid identities when the app backgrounds',
      (tester) async {
    await show(
        tester,
        IncomingLikesScreen(
            loader: (_, __) async => {
                  'status': true,
                  'count': 1,
                  'unlocked': true,
                  'data': [
                    {'id': 2, 'fullname': 'Paid Identity', 'images': []}
                  ]
                }));
    expect(find.text('Paid Identity'), findsOneWidget);
    tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.inactive);
    await tester.pumpAndSettle();
    expect(find.text('Paid Identity'), findsNothing);
    await tester.pumpWidget(const SizedBox());
    tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.resumed);
  });

  testWidgets('locked notification renders neither legacy name nor profile',
      (tester) async {
    final controller = ScrollController();
    addTearDown(controller.dispose);
    await show(
        tester,
        PersonalNotificationPage(
            controller: controller,
            onUserTap: (_) => fail('Locked profile opened'),
            userNotification: [
              UserNotificationData(
                  type: 4,
                  locked: true,
                  message: 'Hidden Liker liked you',
                  user: UserData(id: 2, fullname: 'Hidden Liker'))
            ]));
    expect(find.text('Hidden Liker'), findsNothing);
    expect(find.text('Someone likes you'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('Explore and navigation fit a narrow screen with larger text',
      (tester) async {
    await show(
        tester,
        Column(children: [
          const Expanded(child: ExploreHub()),
          KetuaNavigation(
              labels: const ['Swipe', 'Explore', 'Likes', 'Chats', 'Me'],
              selected: 1,
              onSelect: (_) {})
        ]),
        scale: 1.5);
    expect(find.text('Events & tickets'), findsOneWidget);
    expect(find.text('Watch live'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('VIP lives show invitation-only rooms and clear ticket price',
      (tester) async {
    await show(
        tester,
        LiveRoomsScreen(
            embedded: true,
            vipOnly: true,
            loader: () async => {
                  'status': true,
                  'available': true,
                  'data': [
                    {
                      'id': 'one',
                      'title': 'Public show',
                      'private': false,
                      'amount_minor': 0,
                      'currency_code': 'UGX'
                    },
                    {
                      'id': 'two',
                      'title': 'After hours',
                      'private': true,
                      'amount_minor': 10000,
                      'currency_code': 'UGX'
                    },
                  ]
                }));
    expect(find.text('Public show'), findsNothing);
    expect(find.text('After hours'), findsOneWidget);
    expect(find.text('UGX 10,000'), findsOneWidget);
    expect(tester.takeException(), isNull);
    await tester.pumpWidget(const SizedBox());
  });

  testWidgets('live upgrade does not claim unused free entries are exhausted',
      (tester) async {
    await show(
        tester,
        LiveRoomsScreen(
            embedded: true,
            loader: () async => {
                  'status': true,
                  'available': true,
                  'data': [],
                  'allowance': {'remaining': 3, 'unlimited': false}
                }));
    await tester.tap(find.text('Upgrade'));
    await tester.pumpAndSettle();
    expect(find.text('More free live entries'), findsOneWidget);
    expect(find.textContaining('You’ve used your 3'), findsNothing);
    await tester.pumpWidget(const SizedBox());
  });

  testWidgets('service studio separates bookings from offerings',
      (tester) async {
    await show(
        tester,
        ProviderServicesScreen(
            loader: () async => {
                  'status': true,
                  'places': [],
                  'events': [],
                  'slots': [],
                  'bookings': [
                    {
                      'title': 'Weekend stay',
                      'status': 'requested',
                      'payment_status': 'unpaid',
                      'quantity': 1,
                      'starts_at': '2026-11-05 12:00:00',
                      'ends_at': '2026-11-06 12:00:00'
                    }
                  ]
                }));
    expect(find.text('Add your first service'), findsOneWidget);
    await tester.tap(find.text('Bookings').last);
    await tester.pumpAndSettle();
    expect(find.text('Weekend stay'), findsOneWidget);
    expect(find.text('Add your first service'), findsNothing);
    expect(tester.takeException(), isNull);
  });
}
