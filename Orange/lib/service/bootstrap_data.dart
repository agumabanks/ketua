import 'package:ketua_ui/api_provider/api_provider.dart';
import 'package:ketua_ui/model/setting_model.dart';
import 'package:ketua_ui/model/user/registration_user.dart';

class BootstrapData {
  final SettingModel settings;
  final UserModel? profile;
  const BootstrapData(this.settings, this.profile);
  static Future<BootstrapData> load(ApiProvider api,
      {required bool signedIn}) async {
    final values = await Future.wait<Object?>([
      api.getSettingData(),
      if (signedIn) api.fetchMyUserProfile() else Future<Object?>.value(null),
    ]).timeout(const Duration(seconds: 20));
    return BootstrapData(values[0] as SettingModel, values[1] as UserModel?);
  }
}
