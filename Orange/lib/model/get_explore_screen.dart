import 'package:ketua_ui/model/user/registration_user.dart';

class GetExploreScreen {
  GetExploreScreen({
    this.discoveryRevision,
    this.replayAvailable = false,
    this.emptyReason,
    bool? status,
    String? message,
    List<UserData>? data,
  }) {
    _status = status;
    _message = message;
    _data = data;
  }

  GetExploreScreen.fromJson(dynamic json) {
    discoveryRevision = int.tryParse('${json['discovery_revision']}');
    replayAvailable = json['replay_available'] == true;
    emptyReason = json['empty_reason'] ?? json['code'];
    _status = json['status'];
    _message = json['message'];
    if (json['data'] != null) {
      _data = [];
      json['data'].forEach((v) {
        _data?.add(UserData.fromJson(v));
      });
    }
  }

  int? discoveryRevision;
  bool replayAvailable = false;
  String? emptyReason;
  bool? _status;
  String? _message;
  List<UserData>? _data;

  GetExploreScreen copyWith({
    bool? status,
    String? message,
    List<UserData>? data,
  }) =>
      GetExploreScreen(
        discoveryRevision: discoveryRevision,
        replayAvailable: replayAvailable,
        emptyReason: emptyReason,
        status: status ?? _status,
        message: message ?? _message,
        data: data ?? _data,
      );

  bool? get status => _status;

  String? get message => _message;

  List<UserData>? get data => _data;

  Map<String, dynamic> toJson() {
    final map = <String, dynamic>{};
    map['discovery_revision'] = discoveryRevision;
    map['replay_available'] = replayAvailable;
    map['empty_reason'] = emptyReason;
    map['status'] = _status;
    map['message'] = _message;
    if (_data != null) {
      map['data'] = _data?.map((v) => v.toJson()).toList();
    }
    return map;
  }
}
