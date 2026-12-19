import 'dart:convert';
import 'package:ketua_ui/api_provider/api_provider.dart';
import 'package:ketua_ui/screen/message_screen/server_chat_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:get/get.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:ketua_ui/generated/l10n.dart';
import 'package:ketua_ui/model/user/registration_user.dart';
import 'package:ketua_ui/screen/search_screen/search_screen.dart';
import 'package:ketua_ui/screen/search_screen/search_screen_view_model.dart';
import 'package:ketua_ui/screen/search_screen/widgets/search_bar_area.dart';
import 'package:ketua_ui/screen/auth_screen/phone_sign_in_screen.dart';
import 'package:ketua_ui/service/session_manager.dart';
import 'package:ketua_ui/utils/ketua_theme.dart';
class BlockedPeerApi extends ApiProvider {
 bool available=false;
 @override
 Future<Map<String,dynamic>> chatMessages(String id,{int? beforeId,int count=50,List<int> knownIds=const []}) async => {'status':true,'data':[],'can_send':available,'is_blocked':false};
}
void main() {
 setUp(() async {
  FlutterSecureStorage.setMockInitialValues({});
  SessionManager.instance=SessionManager();
  await SessionManager.instance.storage.erase();
  await SessionManager.instance.setAuthToken('fixture-token');
  SessionManager.instance.setUser(UserData(id:1,dob:'1990-01-01'));
  await S.load(const Locale('en'));
 });
 tearDown(()=>Get.reset());
 testWidgets('interest search sends the text actually shown in the field', (tester) async {
  final queries=<String?>[];
  await http.runWithClient(() async {
   final model=SearchScreenViewModel()..selectedTab='Walking'..selectedTabId=7;
   model.searchController.text='Previous query';
   await tester.pumpWidget(GetMaterialApp(theme:KetuaTheme.dark,home:Scaffold(body:SearchBarArea(searchController:model.searchController,selectedTab:model.selectedTab,tabList:const [],onBackBtnTap:model.onBackBtnTap,onSearchBtnTap:model.onSearchingUser,onLocationTap:(){},onTabSelect:model.onTabSelect,viewModel:model))));
   expect(tester.widget<TextField>(find.byType(TextField)).controller!.text,'Previous query');
   await tester.enterText(find.byType(TextField),'New query');
   await tester.pump(const Duration(milliseconds:400));
   await tester.pump();
   expect(queries,['New query']);
   await tester.pumpWidget(const SizedBox()); model.dispose();
  },()=>MockClient((r) async {queries.add(Uri.splitQueryString(r.body)['keyword']);return http.Response('{"status":true,"data":[]}',200);}));
 });
 testWidgets('no results explains the next step and clear search reloads people', (tester) async {
  await http.runWithClient(() async {
   await tester.pumpWidget(GetMaterialApp(theme:KetuaTheme.dark,home:const SearchScreen()));
   await tester.pump(const Duration(milliseconds:400));await tester.pump();
   await tester.enterText(find.byType(TextField),'Nobody');
   await tester.pump(const Duration(milliseconds:400));await tester.pump();
   expect(find.text('No people found'),findsOneWidget);
   expect(find.text('Clear search'),findsOneWidget);
   await tester.tap(find.text('Clear search'));
   await tester.pump(const Duration(milliseconds:400));await tester.pump();
   expect(tester.widget<TextField>(find.byType(TextField)).controller!.text,isEmpty);
   expect(find.textContaining('Returned person'),findsOneWidget);
   expect(find.text('No people found'),findsNothing);
   await tester.pumpWidget(const SizedBox());
  },()=>MockClient((r) async {
   final query=Uri.splitQueryString(r.body)['keyword'];
   return http.Response(jsonEncode({'status':true,'data':query=='Nobody'?[]:[{'id':2,'fullname':'Returned person','dob':'1990-01-01'}]}),200);
  }));
 });
 testWidgets('a peer block is explained and unblocking restores the composer', (tester) async {
  final api=BlockedPeerApi();
  await tester.pumpWidget(GetMaterialApp(theme:KetuaTheme.dark,home:ServerChatScreen(receiverId:2,name:'Fixture',api:api)));
  await tester.pumpAndSettle();
  expect(find.text('Messaging is unavailable in this conversation.'),findsOneWidget);
  expect(find.text('Checking your connection…'),findsNothing);
  expect(find.byTooltip('Attachments').hitTestable(),findsOneWidget);
  expect(tester.widget<IconButton>(find.ancestor(of:find.byTooltip('Attachments'),matching:find.byType(IconButton)).first).onPressed,isNull);
  api.available=true;
  await tester.pump(const Duration(seconds:3));await tester.pumpAndSettle();
  expect(find.text('Messaging is unavailable in this conversation.'),findsNothing);
  expect(tester.widget<IconButton>(find.ancestor(of:find.byTooltip('Attachments'),matching:find.byType(IconButton)).first).onPressed,isNotNull);
  await tester.pumpWidget(const SizedBox());
 });
 testWidgets('phone entry and Continue fit a small phone without scrolling', (tester) async {
  tester.view.physicalSize=const Size(320,640);tester.view.devicePixelRatio=1;
  addTearDown(tester.view.resetPhysicalSize);addTearDown(tester.view.resetDevicePixelRatio);
  await tester.pumpWidget(GetMaterialApp(theme:KetuaTheme.dark,home:const PhoneSignInScreen()));
  await tester.pumpAndSettle();
  expect(find.text('Continue').hitTestable(),findsOneWidget);
  expect(find.byType(TextField).hitTestable(),findsOneWidget);
  expect(tester.takeException(),isNull);
 });
}
