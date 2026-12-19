import 'package:flutter/material.dart';
import 'package:ketua_ui/api_provider/api_provider.dart';
import 'package:ketua_ui/service/session_manager.dart';
import 'package:ketua_ui/utils/const_res.dart';
class EventCover extends StatelessWidget {
  final String kind,id;
  final bool available;
  final double height;
  const EventCover({super.key,required this.kind,required this.id,required this.available,this.height=170});
  @override
  Widget build(BuildContext context){
    const fallback=DecoratedBox(decoration:BoxDecoration(gradient:LinearGradient(begin:Alignment.topLeft,end:Alignment.bottomRight,colors:[Color(0xFF493047),Color(0xFF232740)])),child:Center(child:Icon(Icons.sensors_rounded,color:Color(0xFFFFB8D1),size:40)));
    final headers=ApiProvider().authHeaders();final owner=SessionManager.instance.getUserID();
    final uri=Uri.parse('${ConstRes.aBaseUrl}event-covers/$kind/$id').replace(queryParameters:{'viewer':'$owner','session':'${headers['Authorization']?.hashCode??0}'});
    return SizedBox(height:height,width:double.infinity,child:available?Image.network('$uri',headers:headers,fit:BoxFit.cover,cacheWidth:800,errorBuilder:(_,__,___)=>fallback):fallback);
  }
}
