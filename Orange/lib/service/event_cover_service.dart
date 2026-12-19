import 'dart:convert';
import 'package:http/http.dart' as http;
import 'package:image_picker/image_picker.dart';
import 'package:ketua_ui/api_provider/api_provider.dart';
import 'package:ketua_ui/utils/const_res.dart';

Future<XFile?> pickEventCover() => ImagePicker().pickImage(source:ImageSource.gallery,maxWidth:1920,maxHeight:1920,imageQuality:86);
Future<Map<String,dynamic>> uploadEventCover(String kind,String id,XFile file)async{
  final request=http.MultipartRequest('POST',Uri.parse('${ConstRes.aBaseUrl}event-covers'));
  request.headers.addAll(ApiProvider().authHeaders());request.fields.addAll({'kind':kind,'id':id});request.files.add(await http.MultipartFile.fromPath('cover',file.path));
  final response=await http.Response.fromStream(await request.send()).timeout(const Duration(seconds:35));
  final body=jsonDecode(response.body);if(body is! Map<String,dynamic>)throw StateError('Cover upload unavailable.');return body;
}
