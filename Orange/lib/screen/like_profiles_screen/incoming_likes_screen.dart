import 'package:ketua_ui/common/ketua_surfaces.dart';
import 'dart:convert';
import 'package:ketua_ui/service/session_manager.dart';
import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:http/http.dart' as http;
import 'package:ketua_ui/api_provider/api_provider.dart';
import 'package:ketua_ui/common/common_ui.dart';
import 'package:ketua_ui/common/custom_image.dart';
import 'package:ketua_ui/common/ketua_copy.dart';
import 'package:ketua_ui/model/user/registration_user.dart';
import 'package:ketua_ui/screen/subscription_sheet/plans_view.dart';
import 'package:ketua_ui/screen/user_detail_screen/user_detail_screen.dart';
import 'package:ketua_ui/utils/const_res.dart';

class IncomingLikesScreen extends StatefulWidget {
  final Future<Map<String, dynamic>> Function(String sort, int page)? loader;
  const IncomingLikesScreen({super.key, this.loader});
  @override
  State<IncomingLikesScreen> createState() => _IncomingLikesScreenState();
}

class _IncomingLikesScreenState extends State<IncomingLikesScreen>
    with WidgetsBindingObserver {
  Map<String, dynamic>? result;
  List<Map<String, dynamic>> rows = [];
  String sort = 'recommended';
  int page = 1;
  bool loading = false, failed = false, acting = false;
  bool _foreground = true;
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    SessionManager.instance.activeTab.addListener(activated);
    load();
  }

  void activated() {
    if (SessionManager.instance.activeTab.value == 2) {
      load();
    } else {
      _hideIdentities();
    }
  }

  void _hideIdentities() {
    if (mounted && result?['unlocked'] == true)
      setState(() {
        result = {...result!, 'unlocked': false};
        rows = [];
      });
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    _foreground = state == AppLifecycleState.resumed;
    if (!_foreground) _hideIdentities();
    if (state == AppLifecycleState.resumed &&
        SessionManager.instance.activeTab.value == 2) load();
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    SessionManager.instance.activeTab.removeListener(activated);
    super.dispose();
  }

  Future<void> upgrade() async {
    await Get.bottomSheet(const PlansView(), isScrollControlled: true);
    if (mounted) await load();
  }

  String t(String key) => KetuaCopy.text(context, key);
  Future<void> load({bool more = false}) async {
    if (loading) return;
    final owner = SessionManager.instance.getUserID();
    setState(() {
      loading = true;
      if (!more && result?['unlocked'] == true) {
        result = {...result!, 'unlocked': false};
        rows = [];
      }
    });
    try {
      final next = more ? page + 1 : 1;
      Map<String, dynamic> body;
      if (widget.loader != null) {
        body = await widget.loader!(sort, next);
      } else {
        final response = await http
            .get(
                Uri.parse(
                    '${ConstRes.aBaseUrl}likes/incoming?sort=$sort&page=$next'),
                headers: ApiProvider().authHeaders())
            .timeout(const Duration(seconds: 15));
        if (response.statusCode != 200) throw StateError('Likes unavailable');
        body = jsonDecode(response.body) as Map<String, dynamic>;
      }
      if (body['status'] != true) throw StateError('Likes unavailable');
      if (owner != SessionManager.instance.getUserID()) return;
      if (!_foreground ||
          (widget.loader == null &&
              SessionManager.instance.activeTab.value >= 0 &&
              SessionManager.instance.activeTab.value != 2)) {
        body = {...body, 'unlocked': false, 'data': []};
      }
      if (mounted)
        setState(() {
          result = body;
          failed = false;
          page = next;
          final data = (body['data'] as List).cast<Map<String, dynamic>>();
          rows = more ? [...rows, ...data] : data;
        });
    } catch (_) {
      if (mounted) setState(() => failed = true);
    } finally {
      if (mounted) setState(() => loading = false);
    }
  }

  Future<void> like(UserData user) async {
    if (acting) return;
    setState(() => acting = true);
    try {
      final response = await ApiProvider().matchLike(user.id);
      CommonUI.snackBar(
          message: response['status'] == true
              ? t(response['matched'] == true ? 'It’s a match!' : 'Liked')
              : response['message']);
      if (response['status'] == true) await load();
    } catch (_) {
      CommonUI.snackBar(message: t('Unable to load likes'));
    } finally {
      if (mounted) setState(() => acting = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final count = result?['count'] ?? 0;
    final unlocked = result?['unlocked'] == true;
    return RefreshIndicator(
        onRefresh: () => load(),
        child: ListView(
            key: const PageStorageKey('incoming_likes'),
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsets.fromLTRB(20, 8, 20, 24),
            children: [
              PageHeading(
                  title: 'Likes',
                  eyebrow: 'A little chemistry',
                  trailing: StatusPill(
                      '$count ${count == 1 ? 'admirer' : 'admirers'}',
                      color: const Color(0xFFFF9DBA),
                      icon: Icons.favorite_rounded)),
              if (!unlocked && count > 0)
                Container(
                    padding: const EdgeInsets.all(22),
                    decoration: BoxDecoration(
                        borderRadius: BorderRadius.circular(28),
                        gradient: const LinearGradient(
                            begin: Alignment.topLeft,
                            end: Alignment.bottomRight,
                            colors: [
                              Color(0xFF3D2938),
                              Color(0xFF28233A),
                              Color(0xFF1D2631)
                            ]),
                        border:
                            Border.all(color: warmGold.withValues(alpha: .18))),
                    child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          const StatusPill('GOLD ACCESS',
                              icon: Icons.diamond_outlined),
                          const SizedBox(height: 26),
                          Text(
                              count == 1
                                  ? 'Someone caught your vibe.'
                                  : '$count people caught your vibe.',
                              style: const TextStyle(
                                  fontSize: 28,
                                  height: 1.15,
                                  fontWeight: FontWeight.w800,
                                  letterSpacing: -.7)),
                          const SizedBox(height: 12),
                          const Text('See who likes you. Make your next move.',
                              style: TextStyle(
                                  color: Colors.white60,
                                  height: 1.5,
                                  fontSize: 13)),
                          const SizedBox(height: 24),
                          SizedBox(
                              width: double.infinity,
                              child: FilledButton.icon(
                                  onPressed: upgrade,
                                  icon: const Icon(Icons.lock_open_rounded,
                                      size: 18),
                                  label: const Text('Unlock Likes with Gold'))),
                        ])),
              if (loading)
                const Padding(
                    padding: EdgeInsets.only(top: 18),
                    child: LinearProgressIndicator(minHeight: 2)),
              if (failed)
                TextButton.icon(
                    onPressed: () => load(),
                    icon: const Icon(Icons.refresh),
                    label: const Text('Couldn’t refresh Likes. Retry')),
              if (result != null && count == 0)
                const EmptyPanel(
                    icon: Icons.favorite_outline_rounded,
                    title: 'Good chemistry takes a moment',
                    subtitle:
                        'Keep exploring. Your next connection could be close.'),
              if (result != null && count > 0) ...[
                const SizedBox(height: 20),
                SingleChildScrollView(
                    scrollDirection: Axis.horizontal,
                    child: Row(children: [
                      for (final entry in {
                        'recommended': 'For you',
                        'recent': 'Newest',
                        'stars': 'Stars'
                      }.entries)
                        Padding(
                            padding: const EdgeInsets.only(right: 8),
                            child: ChoiceChip(
                                label: Text(entry.value),
                                selected: sort == entry.key,
                                onSelected: loading
                                    ? null
                                    : (_) {
                                        setState(() => sort = entry.key);
                                        load();
                                      })),
                    ])),
                const SizedBox(height: 16),
                if (!unlocked)
                  GridView.builder(
                      shrinkWrap: true,
                      physics: const NeverScrollableScrollPhysics(),
                      itemCount: result?['preview_count'] ?? 0,
                      gridDelegate:
                          const SliverGridDelegateWithMaxCrossAxisExtent(
                              maxCrossAxisExtent: 230,
                              mainAxisExtent: 180,
                              crossAxisSpacing: 12,
                              mainAxisSpacing: 12),
                      itemBuilder: (_, i) => InkWell(
                          onTap: upgrade,
                          borderRadius: BorderRadius.circular(24),
                          child: Container(
                              decoration: BoxDecoration(
                                  borderRadius: BorderRadius.circular(24),
                                  gradient: LinearGradient(
                                      begin: Alignment.topLeft,
                                      end: Alignment.bottomRight,
                                      colors: i.isEven
                                          ? const [
                                              Color(0xFF3B2B43),
                                              Color(0xFF202734)
                                            ]
                                          : const [
                                              Color(0xFF2E344B),
                                              Color(0xFF392632)
                                            ])),
                              child: const Column(
                                  mainAxisAlignment: MainAxisAlignment.center,
                                  children: [
                                    Icon(Icons.favorite_rounded,
                                        color: Colors.white12, size: 64),
                                    SizedBox(height: 12),
                                    StatusPill('Unlock to connect',
                                        icon: Icons.lock_outline_rounded,
                                        color: Colors.white60)
                                  ]))))
                else
                  LayoutBuilder(
                      builder: (context, box) => GridView.builder(
                          shrinkWrap: true,
                          physics: const NeverScrollableScrollPhysics(),
                          itemCount: rows.length,
                          gridDelegate:
                              SliverGridDelegateWithFixedCrossAxisCount(
                                  crossAxisCount: box.maxWidth < 290 ||
                                          MediaQuery.textScalerOf(context)
                                                  .scale(1) >
                                              1.3
                                      ? 1
                                      : 2,
                                  mainAxisExtent: 300,
                                  crossAxisSpacing: 12,
                                  mainAxisSpacing: 12),
                          itemBuilder: (_, i) {
                            final row = rows[i];
                            final user = UserData.fromJson(row);
                            return ClipRRect(
                                borderRadius: BorderRadius.circular(25),
                                child: Stack(fit: StackFit.expand, children: [
                                  CustomImage(
                                      image: user.profileImage,
                                      fullname: user.fullname,
                                      width: double.infinity,
                                      height: 300,
                                      radius: 0,
                                      cacheWidth: 600),
                                  const DecoratedBox(
                                      decoration: BoxDecoration(
                                          gradient: LinearGradient(
                                              begin: Alignment.center,
                                              end: Alignment.bottomCenter,
                                              colors: [
                                        Colors.transparent,
                                        Colors.black
                                      ]))),
                                  if (row['star'] == true)
                                    const Positioned(
                                        top: 12,
                                        left: 12,
                                        child: StatusPill('STAR',
                                            icon: Icons.star_rounded,
                                            color: Color(0xFFB9C8FF))),
                                  Positioned(
                                      left: 14,
                                      right: 14,
                                      bottom: 14,
                                      child: Column(
                                          crossAxisAlignment:
                                              CrossAxisAlignment.start,
                                          children: [
                                            Text(
                                                '${user.fullname ?? 'Connection'}${row['age'] == null ? '' : ', ${row['age']}'}',
                                                maxLines: 1,
                                                overflow: TextOverflow.ellipsis,
                                                style: const TextStyle(
                                                    fontSize: 18,
                                                    fontWeight:
                                                        FontWeight.w800)),
                                            if ((row['common_interests']
                                                        as List? ??
                                                    [])
                                                .isNotEmpty)
                                              const Padding(
                                                  padding:
                                                      EdgeInsets.only(top: 4),
                                                  child: Text(
                                                      'Shared interests',
                                                      style: TextStyle(
                                                          fontSize: 11,
                                                          color:
                                                              Colors.white70))),
                                            const SizedBox(height: 10),
                                            Row(children: [
                                              Expanded(
                                                  child: OutlinedButton(
                                                      onPressed: () => Get.to(
                                                          () =>
                                                              UserDetailScreen(
                                                                  userData:
                                                                      user)),
                                                      child: const Text(
                                                          'Profile'))),
                                              const SizedBox(width: 8),
                                              IconButton.filled(
                                                  onPressed: acting
                                                      ? null
                                                      : () => like(user),
                                                  tooltip: 'Like back',
                                                  icon: const Icon(
                                                      Icons.favorite_rounded,
                                                      size: 20))
                                            ]),
                                          ])),
                                ]));
                          })),
                if (unlocked && result?['has_more'] == true)
                  TextButton(
                      onPressed: loading ? null : () => load(more: true),
                      child: const Text('More likes')),
              ],
            ]));
  }
}
