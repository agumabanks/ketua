import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:ketua_ui/screen/create_profile_screen/widget/profile_area_picker.dart';
void main(){
 testWidgets('area selection uses labelled steps and commits only after confirmation',(t)async{
  ProfileArea? chosen;
  final country=TextEditingController(text:'Uganda'),district=TextEditingController(),town=TextEditingController();
  await t.pumpWidget(MaterialApp(home:Scaffold(body:ProfileAreaCard(country:country,district:district,town:town,locating:false,detect:()async{},select:(v)=>chosen=v))));
  expect(find.text('Your exact location stays private.'),findsOneWidget);
  await t.tap(find.text('Choose my area'));await t.pump();
  await t.runAsync(()=>Future<void>.delayed(const Duration(milliseconds:150)));await t.pumpAndSettle();
  expect(find.text('Choose district'),findsOneWidget);
  await t.enterText(find.byType(TextField),'Wakiso');await t.pump();await t.tap(find.widgetWithText(ListTile,'Wakiso'));await t.pumpAndSettle();
  await t.enterText(find.byType(TextField),'Kira');await t.pump();expect(chosen,isNull);
  await t.tap(find.text('Use this area'));await t.pumpAndSettle();
  expect(chosen?.country,'Uganda');expect(chosen?.district,'Wakiso District');expect(chosen?.town,'Kira');
  await t.pumpWidget(const SizedBox());country.dispose();district.dispose();town.dispose();
 });
}
