import 'package:firebase_auth/firebase_auth.dart';
import 'package:google_sign_in/google_sign_in.dart';

/// One initialization for the singleton, shared by sign-in and sign-out.
class GoogleAuthService {
  static final instance = GoogleAuthService();
  final Future<void> Function() _initialize;
  final Future<UserCredential> Function() _authenticate;
  Future<void>? _ready;
  GoogleAuthService(
      {Future<void> Function()? initialize,
      Future<UserCredential> Function()? authenticate})
      : _initialize = initialize ?? _defaultInitialize,
        _authenticate = authenticate ?? _defaultAuthenticate;

  static Future<void> _defaultInitialize() => GoogleSignIn.instance.initialize(
      serverClientId: const String.fromEnvironment(
          'KETUA_GOOGLE_SERVER_CLIENT_ID',
          defaultValue:
              '334020715928-918758gll7124dev267f03sbl15miusf.apps.googleusercontent.com'));
  Future<void> initialize() => _ready ??= _initialize();
  Future<UserCredential> signIn() async {
    await initialize();
    return _authenticate();
  }

  Future<void> signOut() async {
    await initialize();
    await GoogleSignIn.instance.signOut();
  }

  static Future<UserCredential> _defaultAuthenticate() async {
    final account = await GoogleSignIn.instance.authenticate();
    final token = account.authentication.idToken;
    if (token == null || token.isEmpty)
      throw FirebaseAuthException(code: 'invalid-credential');
    return FirebaseAuth.instance
        .signInWithCredential(GoogleAuthProvider.credential(idToken: token))
        .timeout(const Duration(seconds: 30));
  }
}
