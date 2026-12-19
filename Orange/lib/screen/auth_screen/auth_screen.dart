import 'dart:io';
import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:stacked/stacked.dart';
import 'package:ketua_ui/common/ketua_wordmark.dart';
import 'package:ketua_ui/generated/l10n.dart';
import 'package:ketua_ui/screen/webview_screen/webview_screen.dart';
import 'package:ketua_ui/utils/asset_res.dart';
import 'package:ketua_ui/utils/color_res.dart';
import 'package:ketua_ui/utils/font_res.dart';
import 'package:ketua_ui/utils/urls.dart';
import 'auth_screen_view_model.dart';
import 'phone_sign_in_screen.dart';
import 'widget/auth_components.dart';

class AuthScreen extends StatelessWidget {
  final AuthScreenViewModel? viewModel;
  const AuthScreen({super.key, this.viewModel});
  @override
  Widget build(BuildContext context) =>
      ViewModelBuilder<AuthScreenViewModel>.reactive(
        viewModelBuilder: () => viewModel ?? AuthScreenViewModel(),
        onViewModelReady: (model) => model.init(0),
        builder: (context, model, _) => Scaffold(
            body: AuthCanvas(
                child: SafeArea(
                    child: LayoutBuilder(
                        builder: (context, constraints) =>
                            SingleChildScrollView(
                                child: Center(
                                    child: ConstrainedBox(
                                        constraints:
                                            const BoxConstraints(maxWidth: 480),
                                        child: Padding(
                                            padding: const EdgeInsets.symmetric(
                                                horizontal: 20, vertical: 18),
                                            child: Column(
                                                crossAxisAlignment:
                                                    CrossAxisAlignment.stretch,
                                                children: [
                                                  Wrap(
                                                      alignment: WrapAlignment
                                                          .spaceBetween,
                                                      crossAxisAlignment:
                                                          WrapCrossAlignment
                                                              .center,
                                                      spacing: 16,
                                                      runSpacing: 8,
                                                      children: [
                                                        const KetuaWordmark(
                                                            size: 29),
                                                        Text(
                                                            'Meet. Vibe. Connect.',
                                                            style: TextStyle(
                                                                fontSize: 11,
                                                                color: ColorRes
                                                                    .textPrimaryDark
                                                                    .withValues(
                                                                        alpha:
                                                                            .7),
                                                                letterSpacing:
                                                                    .2))
                                                      ]),
                                                  const SizedBox(height: 22),
                                                  ClipRRect(
                                                      borderRadius: BorderRadius
                                                          .circular(28),
                                                      child: SizedBox(
                                                          height: (constraints
                                                                          .maxHeight *
                                                                      .43)
                                                                  .clamp(
                                                                      230, 360) +
                                                              (MediaQuery.textScalerOf(
                                                                              context)
                                                                          .scale(
                                                                              1)
                                                                          .clamp(
                                                                              1,
                                                                              2.5) -
                                                                      1) *
                                                                  100,
                                                          child: Stack(
                                                              fit: StackFit
                                                                  .expand,
                                                              children: [
                                                                Image.asset(
                                                                    'assets/images/ketua_auth_2.jpg',
                                                                    fit: BoxFit
                                                                        .cover,
                                                                    alignment:
                                                                        const Alignment(
                                                                            0,
                                                                            -.4),
                                                                    cacheWidth:
                                                                        960),
                                                                const DecoratedBox(
                                                                    decoration: BoxDecoration(
                                                                        gradient: LinearGradient(
                                                                            begin:
                                                                                Alignment.topCenter,
                                                                            end: Alignment.bottomCenter,
                                                                            colors: [
                                                                      Color(
                                                                          0x050E0E12),
                                                                      Color(
                                                                          0x300E0E12),
                                                                      Color(
                                                                          0xEE0E0E12)
                                                                    ],
                                                                            stops: [
                                                                      0,
                                                                      .4,
                                                                      1
                                                                    ]))),
                                                                Positioned(
                                                                    left: 22,
                                                                    right: 22,
                                                                    top: 20,
                                                                    child: Container(
                                                                        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 7),
                                                                        decoration: BoxDecoration(color: Colors.black.withValues(alpha: .3), borderRadius: BorderRadius.circular(30), border: Border.all(color: Colors.white.withValues(alpha: .2))),
                                                                        child: const Row(mainAxisSize: MainAxisSize.min, children: [
                                                                          Icon(
                                                                              Icons.favorite_rounded,
                                                                              color: Color(0xFFFF9BB4),
                                                                              size: 13),
                                                                          SizedBox(
                                                                              width: 6),
                                                                          Flexible(
                                                                              child: Text('A little closer to your people', style: TextStyle(color: Colors.white, fontSize: 11)))
                                                                        ]))),
                                                                const Positioned(
                                                                    left: 22,
                                                                    right: 20,
                                                                    bottom: 22,
                                                                    child: Column(
                                                                        crossAxisAlignment:
                                                                            CrossAxisAlignment.start,
                                                                        children: [
                                                                          Text(
                                                                              'Real people.\nNew possibilities.',
                                                                              style: TextStyle(fontSize: 36, height: 1.05, color: Colors.white, fontFamily: FontRes.heavy, fontWeight: FontWeight.w800, letterSpacing: -.6)),
                                                                          SizedBox(
                                                                              height: 10),
                                                                          Text(
                                                                              'Find a connection that feels like you.',
                                                                              style: TextStyle(fontSize: 13, color: Color(0xFFD5D3D8), height: 1.4))
                                                                        ])),
                                                              ]))),
                                                  const SizedBox(height: 26),
                                                  const Text(
                                                      'Your next connection starts here',
                                                      style: TextStyle(
                                                          fontFamily:
                                                              FontRes.bold,
                                                          fontSize: 23,
                                                          height: 1.15,
                                                          letterSpacing: -.3)),
                                                  const SizedBox(height: 9),
                                                  const Text(
                                                      'Sign in or create an account to get started.',
                                                      style: TextStyle(
                                                          color: ColorRes
                                                              .textSecondaryDark,
                                                          fontSize: 14,
                                                          height: 1.4)),
                                                  const SizedBox(height: 22),
                                                  AuthPrimaryButton(
                                                      label:
                                                          'Continue with phone',
                                                      onPressed: model
                                                              .googleBusy
                                                          ? null
                                                          : () => Get.to(() =>
                                                              const PhoneSignInScreen())),
                                                  const SizedBox(height: 12),
                                                  SocialLoginCard(
                                                      image:
                                                          AssetRes.googleLogo,
                                                      text: model.googleBusy
                                                          ? 'Connecting to Google…'
                                                          : S.current
                                                              .continueWithGoogle,
                                                      onTap: model.googleBusy
                                                          ? null
                                                          : model.onGoogleTap,
                                                      busy: model.googleBusy),
                                                  if (model.authError !=
                                                      null) ...[
                                                    const SizedBox(height: 14),
                                                    AuthNotice(
                                                        message:
                                                            model.authError!)
                                                  ],
                                                  if (const bool
                                                      .fromEnvironment(
                                                      'KETUA_EMAIL_AUTH'))
                                                    Padding(
                                                        padding:
                                                            const EdgeInsets
                                                                .only(top: 12),
                                                        child: SocialLoginCard(
                                                            image: AssetRes
                                                                .icEmail,
                                                            icon: Icons
                                                                .mail_outline_rounded,
                                                            text: S
                                                                .of(context)
                                                                .continueWithEmail,
                                                            onTap: model
                                                                    .googleBusy
                                                                ? null
                                                                : () => model
                                                                    .onLoginTap(
                                                                        1),
                                                            dark: true)),
                                                  if (Platform.isIOS &&
                                                      const bool
                                                          .fromEnvironment(
                                                          'KETUA_APPLE_AUTH'))
                                                    Padding(
                                                        padding:
                                                            const EdgeInsets
                                                                .only(top: 12),
                                                        child: SocialLoginCard(
                                                            image: AssetRes
                                                                .appleLogo,
                                                            text: S.current
                                                                .continueWithApple,
                                                            onTap: model
                                                                    .googleBusy
                                                                ? null
                                                                : model
                                                                    .onAppleTap)),
                                                  const SizedBox(height: 20),
                                                  const Text(
                                                      'By continuing, you agree to our Terms of use and acknowledge our Privacy policy.',
                                                      textAlign:
                                                          TextAlign.center,
                                                      style: TextStyle(
                                                          fontSize: 11,
                                                          height: 1.6,
                                                          color: ColorRes
                                                              .textSecondaryDark)),
                                                  Wrap(
                                                      alignment:
                                                          WrapAlignment.center,
                                                      spacing: 4,
                                                      children: [
                                                        TextButton(
                                                            onPressed: () => Get.to(
                                                                () => WebViewScreen(
                                                                    appBarTitle:
                                                                        'Terms of use',
                                                                    url: Urls
                                                                        .aTermsOfUse)),
                                                            child: const Text(
                                                                'Terms of use',
                                                                style: TextStyle(
                                                                    fontSize:
                                                                        12,
                                                                    color: ColorRes
                                                                        .textPrimaryDark))),
                                                        const Padding(
                                                            padding: EdgeInsets
                                                                .symmetric(
                                                                    vertical:
                                                                        16),
                                                            child: Text('·',
                                                                style: TextStyle(
                                                                    color: ColorRes
                                                                        .textSecondaryDark))),
                                                        TextButton(
                                                            onPressed: () => Get.to(
                                                                () => WebViewScreen(
                                                                    appBarTitle:
                                                                        'Privacy policy',
                                                                    url: Urls
                                                                        .aPrivacyPolicy)),
                                                            child: const Text(
                                                                'Privacy policy',
                                                                style: TextStyle(
                                                                    fontSize:
                                                                        12,
                                                                    color: ColorRes
                                                                        .textPrimaryDark)))
                                                      ]),
                                                ]))))))))),
      );
}

class SocialLoginCard extends StatelessWidget {
  final IconData? icon;
  final String image, text;
  final VoidCallback? onTap;
  final bool busy, dark;
  const SocialLoginCard(
      {super.key,
      this.icon,
      required this.image,
      required this.text,
      required this.onTap,
      this.busy = false,
      this.dark = false});
  @override
  Widget build(BuildContext context) => Material(
      color: dark ? ColorRes.surfaceDark2 : Colors.white,
      borderRadius: BorderRadius.circular(18),
      child: InkWell(
          onTap: onTap,
          borderRadius: BorderRadius.circular(18),
          child: ConstrainedBox(
              constraints: const BoxConstraints(minHeight: 56),
              child: Padding(
                  padding:
                      const EdgeInsets.symmetric(horizontal: 18, vertical: 16),
                  child: Row(
                      mainAxisAlignment: MainAxisAlignment.center,
                      children: [
                        if (busy)
                          const SizedBox(
                              width: 20,
                              height: 20,
                              child: CircularProgressIndicator(
                                  strokeWidth: 2, color: Color(0xFF27272F)))
                        else if (icon != null)
                          Icon(icon,
                              size: 21,
                              color: dark ? Colors.white : Colors.black)
                        else
                          Image.asset(image, height: 20, width: 20),
                        const SizedBox(width: 12),
                        Flexible(
                            child: Text(text,
                                textAlign: TextAlign.center,
                                style: TextStyle(
                                    color: dark
                                        ? Colors.white
                                        : const Color(0xFF23232A),
                                    fontFamily: FontRes.semiBold,
                                    fontSize: 15,
                                    fontWeight: FontWeight.w700))),
                      ])))));
}
