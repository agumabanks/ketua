import 'package:ketua_ui/screen/countries/countries_model.dart';
import 'package:ketua_ui/utils/font_res.dart';
import 'phone_number_input.dart';
import 'widget/phone_country_sheet.dart';
import 'widget/auth_components.dart';
import 'dart:async';
import 'package:firebase_auth/firebase_auth.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/material.dart';
import 'package:ketua_ui/api_provider/api_provider.dart';
import 'package:ketua_ui/screen/auth_screen/auth_screen_view_model.dart';
import 'package:ketua_ui/service/session_manager.dart';
import 'package:ketua_ui/utils/color_res.dart';

class PhoneSignInScreen extends StatefulWidget {
  final bool initialRegistration;
  final ApiProvider? apiProvider;
  const PhoneSignInScreen(
      {super.key, this.initialRegistration = true, this.apiProvider});
  @override
  State<PhoneSignInScreen> createState() => _PhoneSignInScreenState();
}

class _PhoneSignInScreenState extends State<PhoneSignInScreen> {
  final phone = TextEditingController();
  Country country =
      Country(countryCode: 'UG', countryName: 'Uganda', phoneCode: '+256');
  String? resolvedNumber;
  bool resetSucceeded = false;
  final password = TextEditingController();
  final confirmation = TextEditingController();
  final name = TextEditingController();
  late final ApiProvider api = widget.apiProvider ?? ApiProvider();
  bool register = true;
  bool smsOtpEnabled = true;
  bool recovering = false;
  @override
  void initState() {
    super.initState();
    register = widget.initialRegistration;
  }

  bool resolved = false;
  bool showPassword = false;
  bool busy = false;
  String? error;
  @override
  void dispose() {
    for (final c in [phone, password, confirmation, name]) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> submit() async {
    if (busy) return;
    if (!resolved) {
      late final String number;
      late final String countryCode;
      late final String national;
      late final String dialCode;
      try {
        final parsed = parseAccountPhone(phone.text, country.countryCode);
        number = parsed.international;
        countryCode = parsed.isoCode.name;
        national = parsed.formatNsn();
        dialCode = '+${parsed.countryCode}';
      } catch (_) {
        setState(() {
          resetSucceeded = false;
          error =
              'Enter a valid phone number and check the selected country code.';
        });
        return;
      }
      setState(() {
        busy = true;
        error = null;
      });
      try {
        final selected = country.countryCode == countryCode ? country : null;
        final r = await api.resolvePhone(number);
        if (mounted)
          setState(() {
            if (r['status'] == true &&
                (r['next'] == 'password' || r['next'] == 'register')) {
              resolved = true;
              register = r['next'] == 'register';
              smsOtpEnabled = r['sms_otp_enabled'] != false;
              resolvedNumber = number;
              phone.text = national;
              country = selected ??
                  Country(
                      countryCode: countryCode,
                      countryName: countryCode,
                      phoneCode: dialCode);
            } else {
              error = r['message'] ?? 'Please try again.';
            }
          });
      } catch (_) {
        if (mounted)
          setState(() =>
              error = 'Unable to connect. Your number is kept. Try again.');
      } finally {
        if (mounted) setState(() => busy = false);
      }
      return;
    }

    final number = resolvedNumber!;
    String? validation;
    if (register && name.text.trim().length < 2) {
      validation = 'Enter your name.';
    } else if (password.text.isEmpty ||
        ((register || recovering) && password.text.length < 12)) {
      validation = (register || recovering)
          ? 'Use a password of at least 12 characters.'
          : 'Enter your password.';
    } else if ((register || recovering) && confirmation.text != password.text) {
      validation = 'Your passwords must match.';
    }
    if (validation != null) {
      setState(() => error = validation);
      return;
    }
    setState(() {
      busy = true;
      error = null;
      resetSucceeded = false;
    });
    FocusScope.of(context).unfocus();
    try {
      if (register) {
        final policy = await api.resolvePhone(number);
        if (policy['status'] != true) {
          if (mounted)
            setState(() => error = policy['message'] ??
                'Unable to check registration. Try again.');
          return;
        }
        smsOtpEnabled = policy['sms_otp_enabled'] != false;
      }
      final needsSms = recovering || (register && smsOtpEnabled);
      final idToken = needsSms ? await verifyNumber(number) : null;
      if (needsSms && idToken == null) return;
      if (recovering) {
        final result = await api.resetPhonePassword(
            phone: number,
            password: password.text,
            confirmation: confirmation.text,
            idToken: idToken!);
        if (!mounted) return;
        setState(() {
          error = result['message'] ?? 'Unable to reset your password.';
          if (result['status'] == true) {
            recovering = false;
            resetSucceeded = true;
            password.clear();
            confirmation.clear();
          }
        });
        return;
      }
      String? push;
      try {
        push = await FirebaseMessaging.instance
            .getToken()
            .timeout(const Duration(seconds: 5));
      } catch (_) {}
      final result = await api.phoneAccount(
          phone: number,
          password: password.text,
          register: register,
          fullname: name.text.trim(),
          confirmation: confirmation.text,
          deviceToken: push,
          idToken: idToken);
      if (result.status != true) {
        if (mounted)
          setState(() => error = result.message ?? 'Unable to sign in.');
        return;
      }
      password.clear();
      confirmation.clear();
      SessionManager.instance.setBool(key: SessionKeys.isLogin, value: true);
      if (mounted)
        await AuthScreenViewModel().navigateScreen(userData: result.data);
    } on FirebaseAuthException catch (e) {
      if (mounted)
        setState(() => error = e.code == 'invalid-verification-code'
            ? 'That SMS code is incorrect. Please try again.'
            : e.code == 'too-many-requests'
                ? 'Too many requests. Wait before trying again.'
                : 'SMS verification is unavailable. Use another sign-in method or contact support.');
    } catch (_) {
      if (mounted)
        setState(() => error = 'Unable to connect. Please try again.');
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  Future<String?> verifyNumber(String number) async {
    final result = Completer<PhoneAuthCredential?>();
    FirebaseAuthException? failure;
    bool active = true;
    BuildContext? dialogContext;
    await FirebaseAuth.instance.verifyPhoneNumber(
      phoneNumber: number,
      verificationCompleted: (credential) {
        if (active && mounted && !result.isCompleted) {
          result.complete(credential);
          if (dialogContext != null && dialogContext!.mounted)
            Navigator.pop(dialogContext!);
        }
      },
      verificationFailed: (error) {
        if (!active) return;
        failure = error;
        if (!result.isCompleted) result.complete(null);
      },
      codeSent: (verificationId, resendToken) async {
        if (!active || !mounted || result.isCompleted) return;
        final code = TextEditingController();
        final sms = await showDialog<String>(
            context: context,
            builder: (context) {
              dialogContext = context;
              return AlertDialog(
                  title: const Text('Verify your number'),
                  content: TextField(
                      controller: code,
                      keyboardType: TextInputType.number,
                      autofillHints: const [AutofillHints.oneTimeCode],
                      decoration: const InputDecoration(labelText: 'SMS code')),
                  actions: [
                    TextButton(
                        onPressed: () => Navigator.pop(context),
                        child: const Text('Cancel')),
                    FilledButton(
                        onPressed: () =>
                            Navigator.pop(context, code.text.trim()),
                        child: const Text('Verify')),
                  ]);
            });
        dialogContext = null;
        code.dispose();
        if (!result.isCompleted)
          result.complete(sms == null || sms.isEmpty
              ? null
              : PhoneAuthProvider.credential(
                  verificationId: verificationId, smsCode: sms));
      },
      codeAutoRetrievalTimeout: (_) {},
    );
    final credential = await result.future
        .timeout(const Duration(minutes: 3), onTimeout: () => null);
    active = false;
    if (dialogContext != null && dialogContext!.mounted)
      Navigator.pop(dialogContext!);
    if (failure != null) throw failure!;
    if (!mounted || credential == null) return null;
    final account =
        await FirebaseAuth.instance.signInWithCredential(credential);
    return account.user?.getIdToken(true);
  }

  Future<void> chooseCountry() async {
    if (busy || resolved) return;
    FocusScope.of(context).unfocus();
    final selected = await showModalBottomSheet<Country>(
        context: context,
        isScrollControlled: true,
        backgroundColor: ColorRes.surfaceDark,
        shape: const RoundedRectangleBorder(
            borderRadius: BorderRadius.vertical(top: Radius.circular(26))),
        builder: (_) => PhoneCountrySheet(selectedCode: country.countryCode));
    if (mounted && selected != null)
      setState(() {
        country = selected;
        error = null;
      });
  }

  Widget _step(String number, String label, bool active) =>
      Row(mainAxisSize: MainAxisSize.min, children: [
        Container(
            width: 25,
            height: 25,
            alignment: Alignment.center,
            decoration: BoxDecoration(
                color: active ? ColorRes.ketuaAccent : ColorRes.surfaceDark2,
                shape: BoxShape.circle),
            child: Text(number,
                style: const TextStyle(
                    color: Colors.white,
                    fontSize: 11,
                    fontWeight: FontWeight.w700))),
        const SizedBox(width: 8),
        Flexible(
            child: Text(label,
                style: TextStyle(
                    color: active
                        ? ColorRes.textPrimaryDark
                        : ColorRes.textSecondaryDark,
                    fontSize: 12,
                    fontWeight: FontWeight.w600))),
      ]);

  @override
  Widget build(BuildContext context) => Scaffold(
        backgroundColor: ColorRes.bgDark,
        appBar: AppBar(
            title: const Text('Continue with phone',
                style: TextStyle(fontSize: 16, fontWeight: FontWeight.w600)),
            backgroundColor: ColorRes.bgDark,
            centerTitle: true),
        body: AuthCanvas(
            child: SafeArea(
                child: Center(
                    child: ConstrainedBox(
                        constraints: const BoxConstraints(maxWidth: 480),
                        child: AutofillGroup(
                            child: ListView(
                          keyboardDismissBehavior:
                              ScrollViewKeyboardDismissBehavior.onDrag,
                          padding: const EdgeInsets.fromLTRB(24, 18, 24, 28),
                          children: [
                            Column(
                                crossAxisAlignment: CrossAxisAlignment.stretch,
                                children: [
                                  Row(children: [
                                    Expanded(
                                        child: _step(
                                            '1', 'Phone number', !resolved)),
                                    const SizedBox(
                                        width: 36,
                                        child: Padding(
                                            padding: EdgeInsets.symmetric(
                                                horizontal: 16),
                                            child: Divider(
                                                color: ColorRes.borderDark))),
                                    Expanded(
                                        child: _step(
                                            '2',
                                            recovering
                                                ? 'Recovery'
                                                : 'Your account',
                                            resolved))
                                  ]),
                                  const SizedBox(height: 20),
                                  AnimatedSwitcher(
                                      duration:
                                          const Duration(milliseconds: 180),
                                      child: Align(
                                          key: ValueKey(
                                              '$resolved:$register:$recovering'),
                                          alignment: Alignment.centerLeft,
                                          child: Text(
                                              !resolved
                                                  ? 'Your phone number'
                                                  : recovering
                                                      ? 'Reset your password.'
                                                      : register
                                                          ? 'Make it yours.'
                                                          : 'Welcome back.',
                                              style: const TextStyle(
                                                  fontSize: 28,
                                                  height: 1.12,
                                                  letterSpacing: -.6,
                                                  fontFamily: FontRes.bold,
                                                  fontWeight:
                                                      FontWeight.w800)))),
                                  const SizedBox(height: 12),
                                  Text(
                                      !resolved
                                          ? 'Choose your country and enter your number.'
                                          : recovering
                                              ? 'Choose a new password. We’ll verify it’s you with an SMS code before saving it.'
                                              : register
                                                  ? (smsOtpEnabled
                                                      ? 'A few details, then an SMS code to verify your number.'
                                                      : 'Enter your name and choose a password.')
                                                  : 'Enter your password to pick up where you left off.',
                                      style: const TextStyle(
                                          fontSize: 14,
                                          height: 1.55,
                                          color: ColorRes.textSecondaryDark)),
                                  const SizedBox(height: 20),
                                  if (resolved) ...[
                                    Container(
                                        padding: const EdgeInsets.symmetric(
                                            horizontal: 16, vertical: 14),
                                        decoration: BoxDecoration(
                                            color: ColorRes.surfaceDark,
                                            borderRadius:
                                                BorderRadius.circular(16),
                                            border: Border.all(
                                                color: ColorRes.borderDark)),
                                        child: Row(children: [
                                          const Icon(Icons.phone_outlined,
                                              color: ColorRes.textSecondaryDark,
                                              size: 20),
                                          const SizedBox(width: 12),
                                          Expanded(
                                              child: Text(resolvedNumber!,
                                                  style: const TextStyle(
                                                      fontWeight:
                                                          FontWeight.w600,
                                                      fontSize: 15))),
                                          const Icon(Icons.check_circle_outline,
                                              color: ColorRes.ketuaAccent,
                                              size: 19)
                                        ])),
                                  ] else ...[
                                    const Text('Country / region',
                                        style: TextStyle(
                                            fontSize: 13,
                                            fontWeight: FontWeight.w600)),
                                    const SizedBox(height: 9),
                                    Material(
                                        color: ColorRes.surfaceDark2,
                                        borderRadius: BorderRadius.circular(16),
                                        child: InkWell(
                                            onTap: busy ? null : chooseCountry,
                                            borderRadius:
                                                BorderRadius.circular(16),
                                            child: Container(
                                                padding:
                                                    const EdgeInsets.symmetric(
                                                        horizontal: 16,
                                                        vertical: 16),
                                                decoration: BoxDecoration(
                                                    borderRadius:
                                                        BorderRadius.circular(
                                                            16),
                                                    border: Border.all(
                                                        color: ColorRes
                                                            .borderDark)),
                                                child: Row(children: [
                                                  Container(
                                                      padding: const EdgeInsets
                                                          .symmetric(
                                                          horizontal: 8,
                                                          vertical: 5),
                                                      decoration: BoxDecoration(
                                                          color:
                                                              ColorRes.bgDark,
                                                          borderRadius:
                                                              BorderRadius
                                                                  .circular(7)),
                                                      child: Text(
                                                          country.countryCode,
                                                          style:
                                                              const TextStyle(
                                                                  fontWeight:
                                                                      FontWeight
                                                                          .w700,
                                                                  fontSize:
                                                                      12))),
                                                  const SizedBox(width: 12),
                                                  Expanded(
                                                      child: Text(
                                                          country.countryName,
                                                          style:
                                                              const TextStyle(
                                                                  fontSize:
                                                                      15))),
                                                  Text(country.phoneCode,
                                                      style: const TextStyle(
                                                          color: ColorRes
                                                              .textSecondaryDark,
                                                          fontSize: 14)),
                                                  const SizedBox(width: 10),
                                                  const Icon(
                                                      Icons.expand_more_rounded,
                                                      size: 20)
                                                ])))),
                                    const SizedBox(height: 18),
                                    TextField(
                                        key: const ValueKey('phone-number'),
                                        controller: phone,
                                        enabled: !busy,
                                        keyboardType: TextInputType.phone,
                                        autofillHints: const [
                                          AutofillHints.telephoneNumber
                                        ],
                                        textInputAction: TextInputAction.done,
                                        onSubmitted: (_) => submit(),
                                        onChanged: (_) {
                                          if (error != null)
                                            setState(() => error = null);
                                        },
                                        style: const TextStyle(
                                            fontSize: 19, letterSpacing: .5),
                                        decoration: InputDecoration(
                                            labelText: 'Phone number',
                                            hintText:
                                                country.countryCode == 'UG'
                                                    ? '700 123 456'
                                                    : 'Your phone number',
                                            prefixIcon: Padding(
                                                padding:
                                                    const EdgeInsets.fromLTRB(
                                                        16, 16, 12, 16),
                                                child: Text(country.phoneCode,
                                                    style: const TextStyle(
                                                        fontSize: 17,
                                                        color: ColorRes
                                                            .textSecondaryDark))))),
                                    const SizedBox(height: 10),
                                    const Text(
                                        'Local numbers and numbers with a country code both work.',
                                        style: TextStyle(
                                            fontSize: 12,
                                            height: 1.4,
                                            color: ColorRes.textSecondaryDark)),
                                  ],
                                  if (resolved && register) ...[
                                    const SizedBox(height: 22),
                                    TextField(
                                        controller: name,
                                        enabled: !busy,
                                        autofillHints: const [
                                          AutofillHints.name
                                        ],
                                        textCapitalization:
                                            TextCapitalization.words,
                                        textInputAction: TextInputAction.next,
                                        maxLength: 100,
                                        decoration: const InputDecoration(
                                            labelText: 'Your name',
                                            hintText: 'How should we call you?',
                                            counterText: ''))
                                  ],
                                  if (resolved) ...[
                                    const SizedBox(height: 18),
                                    TextField(
                                        controller: password,
                                        enabled: !busy,
                                        obscureText: !showPassword,
                                        autocorrect: false,
                                        enableSuggestions: false,
                                        autofillHints: [
                                          register || recovering
                                              ? AutofillHints.newPassword
                                              : AutofillHints.password
                                        ],
                                        textInputAction: register || recovering
                                            ? TextInputAction.next
                                            : TextInputAction.done,
                                        onSubmitted: (_) {
                                          if (!register && !recovering)
                                            submit();
                                        },
                                        maxLength: 128,
                                        decoration: InputDecoration(
                                            labelText: recovering
                                                ? 'New password'
                                                : 'Password',
                                            counterText: '',
                                            helperText: register || recovering
                                                ? 'Use at least 12 characters.'
                                                : null,
                                            suffixIcon: IconButton(
                                                tooltip: showPassword
                                                    ? 'Hide password'
                                                    : 'Show password',
                                                onPressed: () => setState(() =>
                                                    showPassword =
                                                        !showPassword),
                                                icon: Icon(
                                                    showPassword
                                                        ? Icons
                                                            .visibility_off_outlined
                                                        : Icons
                                                            .visibility_outlined,
                                                    size: 21)))),
                                    if (register || recovering) ...[
                                      const SizedBox(height: 18),
                                      TextField(
                                          controller: confirmation,
                                          enabled: !busy,
                                          obscureText: !showPassword,
                                          autocorrect: false,
                                          enableSuggestions: false,
                                          autofillHints: const [
                                            AutofillHints.newPassword
                                          ],
                                          textInputAction: TextInputAction.done,
                                          onSubmitted: (_) => submit(),
                                          maxLength: 128,
                                          decoration: const InputDecoration(
                                              labelText: 'Confirm password',
                                              counterText: ''))
                                    ],
                                    if (!register)
                                      Align(
                                          alignment: Alignment.centerRight,
                                          child: TextButton(
                                              onPressed: busy
                                                  ? null
                                                  : () => setState(() {
                                                        recovering =
                                                            !recovering;
                                                        password.clear();
                                                        confirmation.clear();
                                                        error = null;
                                                        resetSucceeded = false;
                                                      }),
                                              child: Text(
                                                  recovering
                                                      ? 'Back to sign in'
                                                      : 'Forgot password?',
                                                  style: const TextStyle(
                                                      color:
                                                          ColorRes.ketuaAccent,
                                                      fontSize: 13)))),
                                  ],
                                  if (error != null) ...[
                                    const SizedBox(height: 18),
                                    AuthNotice(
                                        message: error!,
                                        success: resetSucceeded)
                                  ],
                                  const SizedBox(height: 24),
                                  AuthPrimaryButton(
                                      label: !resolved
                                          ? 'Continue'
                                          : recovering
                                              ? 'Verify SMS & reset password'
                                              : register
                                                  ? 'Create account'
                                                  : 'Sign in',
                                      onPressed: busy ? null : submit,
                                      busy: busy),
                                  const SizedBox(height: 18),
                                  if (resolved)
                                    TextButton(
                                        onPressed: busy
                                            ? null
                                            : () => setState(() {
                                                  resolved = false;
                                                  recovering = false;
                                                  resolvedNumber = null;
                                                  password.clear();
                                                  confirmation.clear();
                                                  error = null;
                                                  resetSucceeded = false;
                                                }),
                                        child: const Text(
                                            'Use a different number',
                                            style: TextStyle(
                                                color:
                                                    ColorRes.textSecondaryDark,
                                                fontSize: 13)))
                                  else
                                    const Padding(
                                        padding:
                                            EdgeInsets.symmetric(horizontal: 8),
                                        child: Row(
                                            crossAxisAlignment:
                                                CrossAxisAlignment.start,
                                            children: [
                                              Icon(Icons.lock_outline_rounded,
                                                  size: 15,
                                                  color: ColorRes
                                                      .textSecondaryDark),
                                              SizedBox(width: 8),
                                              Expanded(
                                                  child: Text(
                                                      'Your number helps you sign in securely. It isn’t shown on your public profile.',
                                                      style: TextStyle(
                                                          fontSize: 12,
                                                          height: 1.5,
                                                          color: ColorRes
                                                              .textSecondaryDark)))
                                            ])),
                                ])
                          ],
                        )))))),
      );
}
