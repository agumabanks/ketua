import 'package:ketua_ui/service/session_manager.dart';
import 'package:image_picker/image_picker.dart';
import 'package:ketua_ui/service/event_cover_service.dart';
import 'package:ketua_ui/common/event_cover.dart';
import 'start_live_screen.dart';
import 'live_stage_screen.dart';
import 'package:ketua_ui/common/button/app_back_button.dart';
import 'package:ketua_ui/common/ketua_surfaces.dart';
import 'package:ketua_ui/service/page_data_cache.dart';
import 'package:ketua_ui/screen/commerce/recharge_screen.dart';
import 'package:ketua_ui/screen/commerce/ugx_amount_formatter.dart';
import 'dart:async';
import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:ketua_ui/screen/commerce/commerce_api.dart';
import 'package:ketua_ui/api_provider/api_provider.dart';

class LiveRoomsScreen extends StatefulWidget {
  final bool embedded, vipOnly, active;
  final String? sharedRoomId;
  final Future<Map<String, dynamic>> Function()? loader;
  const LiveRoomsScreen(
      {super.key,
      this.embedded = false,
      this.vipOnly = false,
      this.active = true,
      this.sharedRoomId,
      this.loader});
  @override
  State<LiveRoomsScreen> createState() => _RoomsState();
}

class _RoomsState extends State<LiveRoomsScreen> with WidgetsBindingObserver {
  Timer? _refreshTimer;
  Future<void>? _loadingRequest;

  bool freeOnly = false, sharedUnavailable = false, testMode = false;
  Map<String, dynamic>? allowance;
  List<dynamic> rooms = [];
  bool loading = true, available = false, canHost = false, busy = false;
  String? error;
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    if (widget.active) load(refresh: true);
    _refreshTimer = Timer.periodic(const Duration(seconds: 5), (_) {
      if (mounted &&
          widget.active &&
          !busy &&
          WidgetsBinding.instance.lifecycleState == AppLifecycleState.resumed &&
          ModalRoute.of(context)?.isCurrent == true) load(refresh: true);
    });
  }

  @override
  void dispose() {
    _refreshTimer?.cancel();
    WidgetsBinding.instance.removeObserver(this);
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed && widget.active)
      load(refresh: true);
  }

  @override
  void didUpdateWidget(LiveRoomsScreen oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (widget.active && !oldWidget.active) load(refresh: true);
  }

  Future<void> load({bool refresh = false}) {
    if (_loadingRequest != null) return _loadingRequest!;
    return _loadingRequest = fetchRooms(refresh: refresh).whenComplete(() {
      _loadingRequest = null;
    });
  }

  Future<void> fetchRooms({bool refresh = false}) async {
    final owner = SessionManager.instance.getUserID();
    try {
      final r = await (widget.loader?.call() ??
              (widget.sharedRoomId != null
                  ? commerceRequest('live/rooms/${widget.sharedRoomId}')
                      .then((r) => {
                            ...r,
                            'data': r['status'] == true ? [r['data']] : []
                          })
                  : PageDataCache.instance.load(
                      'live_catalog', () => commerceRequest('live/rooms'),
                      refresh: refresh)))
          .timeout(const Duration(seconds: 12));
      if (widget.sharedRoomId != null && r['code'] == 'live_unavailable') {
        if (mounted && owner == SessionManager.instance.getUserID()) {
          setState(() {
            rooms = [];
            sharedUnavailable = true;
            loading = false;
            error = null;
          });
        }
        return;
      }
      if (r['status'] != true)
        throw StateError(r['message'] ?? 'Live unavailable');
      if (mounted && owner == SessionManager.instance.getUserID())
        setState(() {
          testMode = r['test_mode'] == true;
          sharedUnavailable = false;
          rooms = r['data'] ?? [];
          allowance = r['allowance'] is Map
              ? Map<String, dynamic>.from(r['allowance'])
              : null;
          available = r['available'] == true;
          canHost = r['can_host'] == true;
          loading = false;
          error = null;
        });
    } catch (_) {
      if (mounted && owner == SessionManager.instance.getUserID())
        setState(() {
          error = 'Could not load live rooms. Pull down to retry.';
          loading = false;
        });
    }
  }

  Future<void> create() async {
    final values = await Navigator.of(context).push<Map<String, dynamic>>(
        MaterialPageRoute(builder: (_) => const StartLiveScreen()));
    if (values == null) return;
    final cover = values.remove('_cover') as XFile?;
    setState(() => busy = true);
    try {
      final r = await commerceRequest('live/rooms/create', body: values);
      if (r['status'] != true)
        throw StateError(r['message'] ?? 'Could not create room');
      if (cover != null) {
        try {
          await uploadEventCover('live', '${r['data']['id']}', cover);
        } catch (_) {
          if (mounted)
            ScaffoldMessenger.of(context).showSnackBar(const SnackBar(
                content:
                    Text('Live created. The cover could not be uploaded.')));
        }
      }
      PageDataCache.instance.invalidate('live_catalog');
      if (mounted)
        await Get.to(() =>
            LiveRoomScreen(details: Map<String, dynamic>.from(r['data'])));
      await load(refresh: true);
    } catch (e) {
      if (mounted)
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text('$e')));
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  Future<void> enter(Map<String, dynamic> room) async {
    if (busy) return;
    setState(() => busy = true);
    try {
      // Admission endpoint decides whether an existing ticket is valid; do not
      // charge a second time on a reconnect.
      final r = await commerceRequest('live/rooms/join',
          body: {'room_id': room['id']});
      if (r['code'] == 'live_daily_limit') {
        if (mounted) await Get.to(() => const RechargeScreen(liveLimit: true));
        await load(refresh: true);
        return;
      }
      if (r['status'] != true) {
        if ((room['amount_minor'] as num) > 0 &&
            '${r['message']}'.contains('Buy a ticket')) {
          if (!mounted) return;
          final bought = await confirmAccountPurchase(context,
              title: 'Live ticket · ${room['title']}',
              kind: 'ticket',
              itemId: '${room['experience_id']}',
              currency: room['currency_code'],
              amount: room['amount_minor']);
          if (!bought) return;
        } else {
          throw StateError(r['message'] ?? 'Room unavailable');
        }
      }
      if (mounted) await Get.to(() => LiveRoomScreen(details: room));
      await load(refresh: true);
    } catch (e) {
      if (mounted)
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text('$e')));
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final visible = rooms
        .where((r) =>
            (widget.sharedRoomId != null || r['unlisted'] != true) &&
            (!widget.vipOnly || r['private'] == true) &&
            (!freeOnly || (num.tryParse('${r['amount_minor']}') ?? 0) == 0))
        .toList();
    return Scaffold(
        appBar: widget.embedded
            ? null
            : AppBar(
                leading: const AppBackButton(), title: const Text('Live now')),
        floatingActionButton: available && canHost
            ? FloatingActionButton.extended(
                onPressed: busy ? null : create,
                icon: const Icon(Icons.videocam_outlined),
                label: const Text('Go live'))
            : null,
        body: RefreshIndicator(
            onRefresh: () => load(refresh: true),
            child: ListView(
                physics: const AlwaysScrollableScrollPhysics(),
                padding: EdgeInsets.fromLTRB(
                    16, 12, 16, 24 + (available && canHost ? 76 : 0)),
                children: [
                  Padding(
                      padding: const EdgeInsets.only(bottom: 12),
                      child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Row(children: [
                              Expanded(
                                  child: Text(
                                      widget.vipOnly ? 'PAID ENTRY' : 'ON AIR',
                                      style: const TextStyle(
                                          color: warmGold,
                                          fontSize: 10,
                                          letterSpacing: 1.6))),
                              const SizedBox(width: 12),
                              StatusPill('${visible.length} live',
                                  color: const Color(0xFFFF769C),
                                  icon: Icons.sensors_rounded),
                            ]),
                            const SizedBox(height: 6),
                            Text(widget.vipOnly ? 'VIP rooms' : 'Live now',
                                style: const TextStyle(
                                    fontSize: 26,
                                    height: 1.15,
                                    fontWeight: FontWeight.w700)),
                          ])),
                  if (testMode)
                    const Padding(
                        padding: EdgeInsets.only(bottom: 12),
                        child: Text(
                            'Test account · Lives are visible only to other test accounts.',
                            style:
                                TextStyle(fontSize: 12, color: Colors.amber))),
                  if (!widget.vipOnly &&
                      allowance != null &&
                      allowance!['unlimited'] != true)
                    Padding(
                        padding: const EdgeInsets.only(bottom: 16),
                        child: Row(children: [
                          const Icon(Icons.bolt_rounded,
                              size: 17, color: warmGold),
                          const SizedBox(width: 6),
                          Expanded(
                              child: Text(
                                  '${allowance!['remaining']} of 3 free entries left today',
                                  style: const TextStyle(
                                      fontSize: 12, color: Colors.white60))),
                          TextButton(
                              onPressed: () => Get.to(() => RechargeScreen(
                                  liveAccess: true,
                                  liveLimit: allowance?['remaining'] == 0)),
                              child: const Text('Upgrade')),
                        ])),
                  if (!widget.vipOnly)
                    Wrap(spacing: 8, children: [
                      ChoiceChip(
                          label: const Text('All lives'),
                          selected: !freeOnly,
                          onSelected: (_) => setState(() => freeOnly = false)),
                      ChoiceChip(
                          label: const Text('Free entry'),
                          selected: freeOnly,
                          onSelected: (_) => setState(() => freeOnly = true))
                    ]),
                  if (loading)
                    const Padding(
                        padding: EdgeInsets.only(top: 20),
                        child: LinearProgressIndicator(minHeight: 2)),
                  if (error != null)
                    TextButton.icon(
                        onPressed: () => load(refresh: true),
                        icon: const Icon(Icons.refresh),
                        label: Text(error!)),
                  if (!loading && visible.isEmpty)
                    EmptyPanel(
                        icon: widget.vipOnly
                            ? Icons.diamond_outlined
                            : Icons.sensors_rounded,
                        title: sharedUnavailable
                            ? 'Live unavailable'
                            : widget.vipOnly
                                ? 'The next VIP show is coming'
                                : 'The stage is quiet',
                        subtitle: sharedUnavailable
                            ? 'This show has ended or is no longer available.'
                            : widget.vipOnly
                                ? 'Choose a show. Buy a ticket. Step inside.'
                                : 'Fresh lives appear here as hosts go on air.'),
                  for (final r in visible)
                    Padding(
                        padding: const EdgeInsets.only(top: 16),
                        child: Material(
                            color: const Color(0xFF1C1924),
                            borderRadius: BorderRadius.circular(26),
                            clipBehavior: Clip.antiAlias,
                            child: InkWell(
                                onTap: busy
                                    ? null
                                    : () => enter(Map<String, dynamic>.from(r)),
                                child: Container(
                                    padding: const EdgeInsets.all(20),
                                    decoration: BoxDecoration(
                                        gradient: LinearGradient(
                                            begin: Alignment.topLeft,
                                            end: Alignment.bottomRight,
                                            colors: (r["private"] == true)
                                                ? const [
                                                    Color(0xFF382B35),
                                                    Color(0xFF1B1B24)
                                                  ]
                                                : const [
                                                    Color(0xFF30213F),
                                                    Color(0xFF182633)
                                                  ])),
                                    child: Column(
                                        crossAxisAlignment:
                                            CrossAxisAlignment.start,
                                        children: [
                                          Row(children: [
                                            StatusPill(
                                                (r["private"] == true)
                                                    ? 'VIP LIVE'
                                                    : 'LIVE',
                                                color: (r["private"] == true)
                                                    ? warmGold
                                                    : const Color(0xFFFF8DB0),
                                                icon: (r["private"] == true)
                                                    ? Icons.diamond_outlined
                                                    : Icons.sensors_rounded),
                                            const Spacer(),
                                            const Icon(Icons.north_east_rounded,
                                                color: Colors.white54, size: 20)
                                          ]),
                                          const SizedBox(height: 16),
                                          if (r['cover_available'] == true)
                                            Padding(
                                                padding: const EdgeInsets.only(
                                                    bottom: 14),
                                                child: ClipRRect(
                                                    borderRadius:
                                                        BorderRadius.circular(
                                                            18),
                                                    child: EventCover(
                                                        kind: 'live',
                                                        id: '${r['id']}',
                                                        available: true,
                                                        height: 140))),
                                          Text('${r['title']}',
                                              style: const TextStyle(
                                                  fontSize: 24,
                                                  fontWeight: FontWeight.w700,
                                                  letterSpacing: -.6)),
                                          const SizedBox(height: 8),
                                          Text(
                                              (r["private"] == true)
                                                  ? 'VIP ticket · gifts welcome'
                                                  : 'Watch live · gifts welcome',
                                              style: const TextStyle(
                                                  fontSize: 12,
                                                  color: Colors.white60)),
                                          const SizedBox(height: 16),
                                          Wrap(
                                              alignment:
                                                  WrapAlignment.spaceBetween,
                                              crossAxisAlignment:
                                                  WrapCrossAlignment.center,
                                              spacing: 16,
                                              runSpacing: 10,
                                              children: [
                                                Text(
                                                    (num.tryParse('${r['amount_minor']}') ??
                                                                0) ==
                                                            0
                                                        ? 'Free entry'
                                                        : '${r['currency_code']} ${UgxAmountFormatter.format((num.tryParse('${r['amount_minor']}') ?? 0).toInt())}',
                                                    style: const TextStyle(
                                                        fontSize: 18,
                                                        fontWeight:
                                                            FontWeight.w700,
                                                        color: warmGold)),
                                                Row(
                                                    mainAxisSize:
                                                        MainAxisSize.min,
                                                    children: [
                                                      Text(
                                                          (num.tryParse('${r['amount_minor']}') ??
                                                                      0) ==
                                                                  0
                                                              ? 'Join live'
                                                              : r['host_id'] ==
                                                                      SessionManager
                                                                          .instance
                                                                          .getUserID()
                                                                  ? 'Resume hosting'
                                                                  : r['ticket_owned'] ==
                                                                          true
                                                                      ? 'Rejoin live'
                                                                      : 'Get ticket',
                                                          style: const TextStyle(
                                                              fontWeight:
                                                                  FontWeight
                                                                      .w700)),
                                                      const SizedBox(width: 6),
                                                      const Icon(
                                                          Icons
                                                              .arrow_forward_rounded,
                                                          size: 18)
                                                    ]),
                                              ]),
                                        ]))))),
                ])));
  }
}

class InviteMemberDialog extends StatefulWidget {
  const InviteMemberDialog({super.key});
  @override
  State<InviteMemberDialog> createState() => _InviteMemberState();
}

class _InviteMemberState extends State<InviteMemberDialog> {
  final query = TextEditingController();
  Timer? debounce;
  List<dynamic> people = [];
  bool loading = false;
  String? error;
  int revision = 0;
  void search(String value) {
    debounce?.cancel();
    final version = ++revision;
    if (value.trim().length < 2) {
      setState(() => people = []);
      return;
    }
    debounce = Timer(const Duration(milliseconds: 350), () async {
      setState(() {
        loading = true;
        error = null;
      });
      try {
        final r = await ApiProvider()
            .searchUser(searchKeyword: value.trim(), start: 0);
        if (mounted && version == revision)
          setState(() => people = r.data ?? []);
      } catch (_) {
        if (mounted && version == revision)
          setState(() => error = 'Search unavailable. Try again.');
      } finally {
        if (mounted && version == revision) setState(() => loading = false);
      }
    });
  }

  @override
  void dispose() {
    debounce?.cancel();
    query.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => AlertDialog(
          title: const Text('Invite a member'),
          content: SizedBox(
              width: 400,
              height: 350,
              child: Column(children: [
                TextField(
                    controller: query,
                    onChanged: search,
                    decoration: const InputDecoration(
                        labelText: 'Search by name',
                        prefixIcon: Icon(Icons.search))),
                if (loading) const LinearProgressIndicator(),
                if (error != null) Text(error!),
                Expanded(
                    child: ListView(children: [
                  for (final p in people)
                    ListTile(
                        title: Text(p.fullname ?? 'Member'),
                        trailing: const Icon(Icons.person_add),
                        onTap: () => Navigator.pop(context, p.id))
                ]))
              ])),
          actions: [
            TextButton(
                onPressed: () => Navigator.pop(context),
                child: const Text('Cancel'))
          ]);
}
