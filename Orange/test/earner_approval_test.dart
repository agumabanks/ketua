import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:get/get.dart';
import 'package:ketua_ui/screen/profile_screen/earnings_withdrawal_screen.dart';
import 'package:ketua_ui/model/notification/user_notification_model.dart';
import 'package:ketua_ui/screen/notification_screen/widgets/personal_notification.dart';

Map<String,dynamic> response(String status) => {'status':true,'data':{
  'balances':[], 'withdrawals':[], 'currencies':[],
  'service_categories': {'events':'Events & tickets','spa':'Spa'},
  'applications': [{'category':'events','status':status,
    if(status=='pending') 'auto_approve_at':'2030-11-10T10:00:00Z'}],
}};
void main(){
  tearDown(() => Get.reset());
  testWidgets('waiting service explains its check and refreshes to an individual approval', (tester) async {
    var status='pending';
    await tester.pumpWidget(GetMaterialApp(home:EarningsWithdrawalScreen(loader:()async=>response(status))));
    await tester.pumpAndSettle();
    expect(find.textContaining('Next check:'),findsOneWidget);
    await tester.tap(find.text('Sell event tickets'));await tester.pumpAndSettle();
    expect(find.textContaining('Your next approval check'),findsOneWidget);
    await tester.tap(find.text('Got it'));await tester.pumpAndSettle();
    status='approved';
    tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.inactive);
    tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.resumed);
    await tester.pumpAndSettle();
    expect(find.text('Approved · tap to start'),findsOneWidget);
    final spa=tester.widget<ListTile>(find.widgetWithText(ListTile,'Offer a spa service'));
    expect(spa.onTap,isNotNull);
  });
  testWidgets('service decision displays a readable Earn notice', (tester) async {
    final notice=UserNotificationData.fromJson({'id':1,'type':8,'action':'earn',
      'message':'Approved: Events & tickets. You can now offer this service.'});
    expect(notice.toJson()['action'],'earn');
    final controller=ScrollController();
    await tester.pumpWidget(GetMaterialApp(home:Scaffold(body:PersonalNotificationPage(
      userNotification:[notice],controller:controller,onUserTap:(_){}))));
    await tester.pumpAndSettle();expect(find.text('Earn update'),findsOneWidget);
    expect(find.textContaining('Events & tickets'),findsOneWidget);
    // Test the real destination without making a network request in the widget test.
    final tile=tester.widget<ListTile>(find.widgetWithText(ListTile,'Earn update'));
    expect(tile.onTap,isNotNull);
    await tester.pumpWidget(const SizedBox());controller.dispose();
  });
}
