import 'package:ketua_ui/common/protected_content.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/services.dart';
import 'package:ketua_ui/utils/const_res.dart';
import 'package:ketua_ui/service/page_data_cache.dart';
import 'package:ketua_ui/service/live_capture_policy.dart';
import 'package:ketua_ui/service/live_media_session.dart';
import 'package:permission_handler/permission_handler.dart';
import 'dart:collection';
import 'live_business_widgets.dart';
export 'live_business_widgets.dart' show GiftCelebration;
import 'package:ketua_ui/service/vip_arrival_sound.dart';
import 'package:ketua_ui/service/session_manager.dart';
import 'live_request_queue.dart';
import 'package:ketua_ui/screen/user_report_screen/report_sheet.dart';
import 'dart:async';
import 'package:ketua_ui/service/connection_monitor.dart';
import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:livekit_client/livekit_client.dart' as lk;
import 'package:ketua_ui/api_provider/api_provider.dart';
import 'package:ketua_ui/common/button/app_back_button.dart';
import 'package:ketua_ui/model/setting_model.dart';
import 'package:ketua_ui/screen/commerce/commerce_api.dart';
import 'package:ketua_ui/screen/commerce/account_wallet_screen.dart';
import 'package:ketua_ui/screen/commerce/recharge_screen.dart';
import 'package:ketua_ui/screen/commerce/ugx_amount_formatter.dart';
import 'package:ketua_ui/screen/profile_screen/earnings_withdrawal_screen.dart';
import 'live_rooms_screen.dart' show InviteMemberDialog;
import 'live_gift_sheet.dart';

class LiveRoomScreen extends StatefulWidget {
  final Map<String, dynamic> details;
  const LiveRoomScreen({super.key, required this.details});
  @override
  State<LiveRoomScreen> createState() => _LiveStageState();
}

class _LiveStageState extends State<LiveRoomScreen>
    with WidgetsBindingObserver {
  final room = lk.Room();
  final capturePolicy = LiveCapturePolicy();
  DateTime? lastQaStats;
  late final LiveMediaSession media = LiveMediaSession(
      disconnectResource: room.disconnect, disposeResource: room.dispose);
  lk.EventsListener<lk.RoomEvent>? listener;
  Timer? heartbeat, poll, celebrate;
  final comment = TextEditingController();
  final events = <int, Map<String, dynamic>>{};
  final requestFeed = ValueNotifier<List<Map<String, dynamic>>>([]);
  List<Map<String, dynamic>> requests = [], comments = [];
  List<Gifts> gifts = [];
  bool connecting = true,
      host = false,
      gifting = false,
      leaving = false,
      sending = false,
      ended = false,
      commentsEnabled = true,
      chatMuted = false;
  bool hasSynced = false, pickingGift = false, joining = false;
  int cursor = 0, wallet = 0, received = 0;
  Map<String, dynamic>? celebration, vipArrival;
  final giftQueue = Queue<Map<String, dynamic>>();
  final vipSound = VipArrivalSound();
  Timer? vipTimer;
  bool showViewerCount = true, vipSoundEnabled = true;
  int lastVipId = 0;
  Future<void>? syncInFlight;
  bool catchupNeeded = false;
  Timer? signalTimer;
  DateTime lastSync = DateTime.fromMillisecondsSinceEpoch(0);
  String? error;
  DateTime? lastRecovery;
  String get id => '${widget.details['id']}';
  bool get online =>
      !connecting &&
      !ended &&
      room.connectionState == lk.ConnectionState.connected;
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    capturePolicy.foreground =
        WidgetsBinding.instance.lifecycleState == AppLifecycleState.resumed;
    ConnectionMonitor.instance.addListener(recoverConnection);
    room.addListener(refresh);
    listener = room.createListener()
      ..on<lk.DataReceivedEvent>((e) {
        if (e.participant == null && e.topic == 'ketua.live.events')
          queueRefresh();
      })
      ..on<lk.RoomDisconnectedEvent>((e) {
        if (!mounted || leaving) return;
        if (e.reason == lk.DisconnectReason.roomDeleted ||
            e.reason == lk.DisconnectReason.roomClosed ||
            e.reason == lk.DisconnectReason.participantRemoved) {
          heartbeat?.cancel();
          setState(() {
            ended = true;
            error = e.reason == lk.DisconnectReason.participantRemoved
                ? 'You were removed from this live.'
                : 'This live has ended.';
          });
        }
      });
    listener?.on<lk.RoomDisconnectedEvent>((_) {
      if (mounted) recoverConnection();
    });
    lastVipId = SessionManager.instance.storage
            .read<int>('vip_seen_${SessionManager.instance.getUserID()}_$id') ??
        0;
    vipSoundEnabled =
        SessionManager.instance.storage.read<bool>('vip_arrival_sound') ?? true;
    loadGifts();
    connect();
  }

  void toast(String text) {
    if (mounted)
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(text)));
  }

  void refresh() {
    if (mounted) setState(() {});
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    capturePolicy.foreground = state == AppLifecycleState.resumed;
    if (host && !joining && online) unawaited(applyCapturePolicy());
    if (state == AppLifecycleState.resumed) {
      if (online)
        sync();
      else
        recoverConnection();
    }
  }

  void recoverConnection() {
    if (!mounted ||
        joining ||
        leaving ||
        ended ||
        media.closing ||
        ConnectionMonitor.instance.health != ConnectionHealth.online ||
        WidgetsBinding.instance.lifecycleState != AppLifecycleState.resumed ||
        ModalRoute.of(context)?.isCurrent != true ||
        room.connectionState != lk.ConnectionState.disconnected) return;
    final now = DateTime.now();
    if (lastRecovery != null &&
        now.difference(lastRecovery!) < const Duration(seconds: 10)) return;
    lastRecovery = now;
    unawaited(connect());
  }

  Future<void> loadGifts() async {
    try {
      final s = await ApiProvider().getSettingData();
      if (mounted)
        setState(() => gifts = (s.data?.gifts ?? [])
            .where((g) => (g.coinPrice ?? 0) > 0)
            .toList());
    } catch (_) {}
  }

  Future<void> connect() async {
    if (!mounted || joining) return;
    joining = true;
    setState(() {
      connecting = true;
      error = null;
      ended = false;
    });
    try {
      final r = await commerceRequest('live/rooms/join', body: {'room_id': id});
      if (r['status'] != true) {
        if (['live_ended', 'live_removed'].contains(r['code'])) {
          ended = true;
        }
        if (r['code'] == 'live_daily_limit' && mounted)
          await Get.to(() => const RechargeScreen(liveLimit: true));
        throw StateError(r['message'] ?? 'This live is unavailable.');
      }
      if (!mounted) return;
      setState(() => host = r['host'] == true);
      await media.run(() async {
        if (!mounted) return;
        if (host) {
          final permissions =
              await [Permission.microphone, Permission.camera].request();
          if (permissions.values.any((p) => !p.isGranted))
            throw StateError(
                'Allow camera and microphone access to host a live.');
          if (!mounted || media.closing) return;
          await lk.LiveKitClient.initialize(
              initialAudioSessionOptions:
                  // Pinned SDK documents this startup-only audio policy.
                  // ignore: experimental_member_use
                  const lk.AudioSessionOptions.communication());
        }
        if (!mounted || media.closing) return;
        await room
            .connect(r['url'], r['token'])
            .timeout(const Duration(seconds: 30));
        if (!mounted || media.closing) return;
        if (host) {
          await room.localParticipant
              ?.setMicrophoneEnabled(capturePolicy.publishMicrophone);
          await room.localParticipant
              ?.setCameraEnabled(capturePolicy.publishCamera);
        }
      });
      if (!mounted || media.closing) return;
      if (host) {
        PageDataCache.instance.invalidate('live_catalog');
        await pulse();
        heartbeat?.cancel();
        heartbeat = Timer.periodic(const Duration(seconds: 30), (_) => pulse());
      }
      if (mounted) setState(() => connecting = false);
      await sync();
      poll?.cancel();
      poll = Timer.periodic(const Duration(seconds: 5), (_) {
        if (WidgetsBinding.instance.lifecycleState == AppLifecycleState.resumed)
          sync();
      });
    } catch (e) {
      await media.disconnect();
      if (mounted)
        setState(() {
          connecting = false;
          error = '$e'.replaceFirst('Bad state: ', '');
        });
    } finally {
      joining = false;
    }
  }

  Future<void> pulse() async {
    try {
      final r =
          await commerceRequest('live/rooms/heartbeat', body: {'room_id': id});
      if (r['status'] != true) throw StateError('The live has ended.');
    } catch (_) {
      heartbeat?.cancel();
      await media.disconnect();
      if (mounted)
        setState(() => error = 'Hosting paused. Reconnect to continue.');
    }
  }

  void queueRefresh() {
    if (syncInFlight != null) {
      catchupNeeded = true;
      return;
    }
    final wait = 750 - DateTime.now().difference(lastSync).inMilliseconds;
    if (wait <= 0) {
      unawaited(sync());
    } else {
      signalTimer ??= Timer(Duration(milliseconds: wait), () {
        signalTimer = null;
        sync();
      });
    }
  }

  Future<void> sync() {
    if (!online) return Future.value();
    if (syncInFlight != null) return syncInFlight!;
    lastSync = DateTime.now();
    return syncInFlight = _sync().whenComplete(() {
      syncInFlight = null;
      if (catchupNeeded) {
        catchupNeeded = false;
        scheduleMicrotask(queueRefresh);
      }
    });
  }

  Future<void> _sync() async {
    try {
      final r =
          await commerceRequest('live/rooms/events?room_id=$id&after=$cursor');
      if (!mounted) return;
      if (r['status'] != true) {
        if (r['code'] == 'live_access_denied') {
          setState(() {
            ended = true;
            error = r['message'] ?? 'This live has ended.';
          });
          heartbeat?.cancel();
          await media.disconnect();
        }
        return;
      }
      unawaited(qaMediaStats());
      final first = !hasSynced;
      hasSynced = true;
      final rows = (r['data'] as List? ?? [])
          .map((e) => Map<String, dynamic>.from(e))
          .toList();
      Map<String, dynamic>? arrival;
      int arrivals = 0;
      setState(() {
        for (final e in rows) {
          final eid = (e['id'] as num).toInt();
          if (!events.containsKey(eid) && !first && e['type'] == 'gift') {
            if (giftQueue.length < 8) giftQueue.add(e);
          }
          if (host && e['type'] == 'arrival' && eid > lastVipId) {
            lastVipId = eid;
            final at = DateTime.tryParse('${e['created_at']}');
            if (at != null && DateTime.now().difference(at).inSeconds < 90) {
              arrival = e;
              arrivals++;
            }
          }
          events[eid] = e;
        }
        cursor = (r['cursor'] as num?)?.toInt() ?? cursor;
        if (events.length > 100) {
          final keys = events.keys.toList()..sort();
          for (final k in keys.take(events.length - 100)) events.remove(k);
        }
        requests = (r['requests'] as List? ?? [])
            .map((e) => Map<String, dynamic>.from(e))
            .toList();
        comments = (r['comments'] as List? ?? [])
            .map((e) => Map<String, dynamic>.from(e))
            .where((e) => e['deleted'] != true)
            .toList();
        commentsEnabled = r['comments_enabled'] == true;
        showViewerCount = r['show_viewer_count'] != false;
        chatMuted = r['chat_muted'] == true;
        received = (r['coins_received'] as num?)?.toInt() ?? 0;
        wallet = (r['wallet'] as num?)?.toInt() ?? 0;
        if (arrival != null) vipArrival = arrival;
      });
      requestFeed.value = List.unmodifiable(requests);
      playNextGift();
      if (arrival != null) {
        vipArrival!['count'] = arrivals;
        SessionManager.instance.storage.write(
            'vip_seen_${SessionManager.instance.getUserID()}_$id', lastVipId);
        vipTimer?.cancel();
        vipTimer = Timer(const Duration(seconds: 7), () {
          if (mounted) setState(() => vipArrival = null);
        });
        if (vipSoundEnabled) unawaited(vipSound.play());
      }
      catchupNeeded = catchupNeeded || r['has_more'] == true;
    } catch (_) {
      /* Realtime delivery and catch-up can recover independently. */
    }
  }

  void playNextGift() {
    if (celebration != null || giftQueue.isEmpty || !mounted || !online) return;
    setState(() => celebration = giftQueue.removeFirst());
    celebrate?.cancel();
    celebrate = Timer(const Duration(seconds: 8), () {
      if (mounted) {
        setState(() => celebration = null);
        playNextGift();
      }
    });
  }

  Future<void> leave() async {
    if (leaving) return;
    leaving = true;
    if (host && !ended) {
      final yes = await showDialog<bool>(
          context: context,
          builder: (c) => AlertDialog(
                  title: const Text('End your live?'),
                  content:
                      const Text('Everyone watching will be disconnected.'),
                  actions: [
                    TextButton(
                        onPressed: () => Navigator.pop(c, false),
                        child: const Text('Keep going')),
                    FilledButton(
                        onPressed: () => Navigator.pop(c, true),
                        child: const Text('End live'))
                  ]));
      if (yes != true) {
        leaving = false;
        return;
      }
      try {
        final r =
            await commerceRequest('live/rooms/end', body: {'room_id': id});
        if (r['status'] != true) throw StateError('End failed');
        PageDataCache.instance.invalidate('live_catalog');
      } catch (_) {
        toast('Could not confirm the live ended. Please retry.');
        leaving = false;
        return;
      }
    }
    heartbeat?.cancel();
    poll?.cancel();
    await media.close();
    if (mounted) Navigator.pop(context);
  }

  Future<void> invite() async {
    final user = await showDialog<int>(
        context: context, builder: (_) => const InviteMemberDialog());
    if (user == null) return;
    try {
      final r = await commerceRequest('live/rooms/invite',
          body: {'room_id': id, 'user_id': user, 'invited': true});
      toast(r['status'] == true
          ? 'Invitation sent. A ticket is required.'
          : '${r['message'] ?? 'Could not invite this member.'}');
    } catch (_) {
      toast('Could not send the invitation.');
    }
  }

  Future<void> pickGift({bool request = false, Gifts? initialGift}) async {
    if (!online || gifting || pickingGift) return;
    setState(() => pickingGift = true);
    await sync();
    if (!mounted || !online) {
      if (mounted) setState(() => pickingGift = false);
      return;
    }
    final choice = await showModalBottomSheet<LiveGiftSelection>(
        context: context,
        isScrollControlled: true,
        showDragHandle: true,
        backgroundColor: const Color(0xFF17151F),
        builder: (c) => LiveGiftSheet(
            gifts: gifts,
            wallet: wallet,
            request: request,
            initialGiftId: initialGift?.id,
            addCoins: () {
              Navigator.pop(c);
              Get.to(() => const AccountWalletScreen());
            }));
    if (mounted) setState(() => pickingGift = false);
    if (choice == null || !mounted || !online) return;
    setState(() => gifting = true);
    try {
      final r = await commerceRequest('live/rooms/gift', body: {
        'room_id': id,
        'gift_id': choice.gift.id,
        if (choice.quantity != 1) 'quantity': choice.quantity,
        'expected_coin_price': choice.total,
        if (choice.note.isNotEmpty) 'request_text': choice.note
      });
      if (r['status'] != true)
        throw StateError(r['message'] ?? 'Gift unavailable');
      if (mounted)
        setState(() => wallet = (r['wallet'] as num?)?.toInt() ?? wallet);
      toast(choice.note.isEmpty
          ? 'Gift delivered.'
          : 'Gift delivered. Your request is with the host.');
      await sync();
    } on StateError catch (e) {
      toast('${e.message}');
    } catch (_) {
      toast(
          'Delivery unconfirmed. Retry the same gift to check its receipt without paying twice.');
    } finally {
      if (mounted) setState(() => gifting = false);
    }
  }

  Future<void> sendComment() async {
    if (!online || sending || comment.text.trim().isEmpty) return;
    setState(() => sending = true);
    final text = comment.text.trim();
    try {
      final r = await commerceRequest('live/rooms/comment',
          body: {'room_id': id, 'body': text});
      if (r['status'] != true)
        throw StateError(r['message'] ?? 'Comment unavailable');
      if (comment.text.trim() == text) comment.clear();
      await sync();
    } catch (e) {
      toast('$e'.replaceFirst('Bad state: ', ''));
    } finally {
      if (mounted) setState(() => sending = false);
    }
  }

  Future<bool> action(String endpoint, Map<String, dynamic> data) async {
    try {
      final r = await commerceRequest('live/rooms/$endpoint',
          body: {'room_id': id, ...data});
      if (r['status'] != true)
        throw StateError(r['message'] ?? 'Action unavailable');
      await sync();
      return true;
    } catch (e) {
      toast('$e'.replaceFirst('Bad state: ', ''));
      return false;
    }
  }

  Future<void> requestQueue() async {
    await sync();
    if (!mounted) return;
    await showModalBottomSheet<void>(
        context: context,
        isScrollControlled: true,
        showDragHandle: true,
        builder: (_) => LiveRequestQueue(
            requests: requestFeed,
            host: host,
            onChange: (event, state) =>
                action('request-state', {'event_id': event, 'state': state})));
  }

  Future<void> moderation(Map<String, dynamic> e) async {
    if (!host) return;
    final choice = await showModalBottomSheet<String>(
        context: context,
        showDragHandle: true,
        builder: (c) => SafeArea(
                child: Column(mainAxisSize: MainAxisSize.min, children: [
              ListTile(
                  title: Text('${e['name']}'),
                  subtitle: const Text('Manage this live only')),
              for (final item in [
                ('delete', 'Remove comment', Icons.delete_outline),
                ('mute', 'Mute comments', Icons.comments_disabled_outlined),
                ('unmute', 'Unmute comments', Icons.chat_bubble_outline),
                ('remove', 'Remove viewer', Icons.person_remove_outlined)
              ])
                ListTile(
                    leading: Icon(item.$3),
                    title: Text(item.$2),
                    onTap: () => Navigator.pop(c, item.$1))
            ])));
    if (choice != null)
      await action('moderate', {
        'action': choice == 'unmute' ? 'mute' : choice,
        'user_id': e['user_id'],
        'event_id': e['id'],
        if (choice == 'mute' || choice == 'unmute') 'enabled': choice == 'mute'
      });
  }

  Future<void> applyCapturePolicy() => media.run(() async {
        if (!mounted || leaving || !host) return;
        try {
          await room.localParticipant
              ?.setMicrophoneEnabled(capturePolicy.publishMicrophone);
          await room.localParticipant
              ?.setCameraEnabled(capturePolicy.publishCamera);
        } catch (_) {
          if (capturePolicy.foreground)
            toast(
                'Could not restore camera or microphone. Check your live controls.');
        }
      });

  // QA builds expose transport counters only, never messages, media or tokens.
  Future<void> qaMediaStats() async {
    if (!kDebugMode || !const bool.fromEnvironment('KETUA_QA')) return;
    final now = DateTime.now();
    if (lastQaStats != null && now.difference(lastQaStats!).inSeconds < 15)
      return;
    lastQaStats = now;
    try {
      for (final participant in room.remoteParticipants.values) {
        for (final publication in participant.videoTrackPublications) {
          final track = publication.track;
          if (track is lk.RemoteVideoTrack) {
            final stats = await track.getReceiverStats();
            debugPrint(
                '[QA live] video frames=${stats?.framesDecoded} bytes=${stats?.bytesReceived}');
          }
        }
        for (final publication in participant.audioTrackPublications) {
          final track = publication.track;
          if (track is lk.RemoteAudioTrack) {
            final stats = await track.getReceiverStats();
            debugPrint('[QA live] audio bytes=${stats?.bytesReceived}');
          }
        }
      }
    } catch (_) {}
  }

  Future<void> camera(String which) => media.run(() => changeCamera(which));
  Future<void> changeCamera(String which) async {
    try {
      final p = room.localParticipant;
      if (which == 'mic') {
        capturePolicy.microphone = !capturePolicy.microphone;
        await p?.setMicrophoneEnabled(capturePolicy.publishMicrophone);
      } else if (which == 'camera') {
        capturePolicy.camera = !capturePolicy.camera;
        await p?.setCameraEnabled(capturePolicy.publishCamera);
      } else {
        final track = p?.videoTrackPublications.firstOrNull?.track;
        final options = track?.currentOptions;
        if (track == null || options is! lk.CameraCaptureOptions) return;
        await track.setCameraPosition(
            options.cameraPosition == lk.CameraPosition.front
                ? lk.CameraPosition.back
                : lk.CameraPosition.front);
      }
    } catch (_) {
      toast('Could not change $which. Please try again.');
    }
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    ConnectionMonitor.instance.removeListener(recoverConnection);
    heartbeat?.cancel();
    poll?.cancel();
    celebrate?.cancel();
    vipTimer?.cancel();
    signalTimer?.cancel();
    unawaited(vipSound.dispose());
    comment.dispose();
    requestFeed.dispose();
    unawaited(listener?.dispose());
    room.removeListener(refresh);
    unawaited(media.close().catchError((Object _) {}));
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final tracks = <lk.VideoTrack>[];
    if (host) {
      for (final p in room.localParticipant?.videoTrackPublications ??
          <lk.LocalTrackPublication<lk.LocalVideoTrack>>[]) {
        if (p.track != null && !p.muted) tracks.add(p.track!);
      }
    } else {
      for (final p in room.remoteParticipants.values) {
        if (p.identity != 'user-${widget.details['host_id']}') continue;
        for (final t in p.videoTrackPublications) {
          if (t.track != null && !t.muted) tracks.add(t.track!);
        }
      }
    }
    final feed = events.values.where((e) => e['type'] == 'gift').toList()
      ..sort((a, b) => (b['id'] as int).compareTo(a['id'] as int));
    final viewers = room.remoteParticipants.length +
        (host ? 0 : 1) -
        (host
            ? 0
            : (room.remoteParticipants.values.any(
                    (p) => p.identity == 'user-${widget.details['host_id']}')
                ? 1
                : 0));
    final pending = requests.where((e) => e['request_state'] == 'sent').length;
    return ProtectedContent(
        child: PopScope(
            canPop: false,
            onPopInvokedWithResult: (didPop, _) {
              if (!didPop) leave();
            },
            child: Scaffold(
                backgroundColor: const Color(0xFF111018),
                resizeToAvoidBottomInset: true,
                body: Stack(fit: StackFit.expand, children: [
                  if (tracks.isNotEmpty)
                    lk.VideoTrackRenderer(tracks.first,
                        fit: lk.VideoViewFit.cover)
                  else
                    const DecoratedBox(
                        decoration: BoxDecoration(
                            gradient: LinearGradient(
                                begin: Alignment.topLeft,
                                end: Alignment.bottomRight,
                                colors: [
                          Color(0xFF302238),
                          Color(0xFF10121E)
                        ]))),
                  const IgnorePointer(
                      child: DecoratedBox(
                          decoration: BoxDecoration(
                              gradient: LinearGradient(
                                  begin: Alignment.topCenter,
                                  end: Alignment.bottomCenter,
                                  colors: [
                        Color(0xC9000000),
                        Colors.transparent,
                        Color(0xEE090810)
                      ],
                                  stops: [
                        0,
                        .38,
                        1
                      ])))),
                  SafeArea(
                      child: Column(children: [
                    Padding(
                        padding: const EdgeInsets.only(right: 12),
                        child: Row(children: [
                          AppBackButton(onPressed: leave),
                          Expanded(
                              child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                Text('${widget.details['title']}',
                                    maxLines: 1,
                                    overflow: TextOverflow.ellipsis,
                                    style: const TextStyle(
                                        fontWeight: FontWeight.w800,
                                        fontSize: 17)),
                                const SizedBox(height: 4),
                                if (widget.details['test_mode'] == true)
                                  const Text('Test live · Test accounts only',
                                      style: TextStyle(
                                          fontSize: 11, color: Colors.amber)),
                                LiveStatusLabel(
                                    online: online,
                                    host: host,
                                    showCount: host || showViewerCount,
                                    viewers: viewers,
                                    fallback: connecting
                                        ? 'Connecting…'
                                        : ended
                                            ? 'Live ended'
                                            : 'Reconnecting…')
                              ])),
                          if (!host)
                            IconButton(
                                tooltip: 'Report live',
                                onPressed: () => Get.bottomSheet(
                                    ReportSheet(
                                        reportId: int.tryParse(
                                            '${widget.details['host_id']}'),
                                        profileImage: null,
                                        age: null,
                                        fullName: 'Live host',
                                        address: '',
                                        reportType: 1),
                                    isScrollControlled: true),
                                icon: const Icon(Icons.flag_outlined)),
                          TextButton(
                              onPressed: leave,
                              child: Text(host ? 'End live' : 'Leave',
                                  style: const TextStyle(color: Colors.white)))
                        ])),
                    if (host)
                      Padding(
                          padding: const EdgeInsets.symmetric(horizontal: 16),
                          child: Row(children: [
                            _pill(
                                Icons.toll_rounded,
                                '${UgxAmountFormatter.format(received)} gift coins',
                                () => Get.to(
                                    () => const EarningsWithdrawalScreen())),
                            const Spacer(),
                            if (host)
                              IconButton(
                                  tooltip: 'Copy live link',
                                  onPressed: () async {
                                    await Clipboard.setData(ClipboardData(
                                        text:
                                            '${ConstRes.base}live/$id${kDebugMode && const bool.fromEnvironment("KETUA_QA") ? "?qa=1" : ""}'));
                                    toast(
                                        'Live link copied. Anyone with it can request entry.');
                                  },
                                  icon: const Icon(Icons.link)),
                            if (widget.details['private'] == true)
                              IconButton(
                                  tooltip: 'Invite member',
                                  onPressed: online ? invite : null,
                                  icon: const Icon(Icons.person_add_outlined))
                          ])),
                    if (host && vipArrival != null)
                      Container(
                          margin: const EdgeInsets.symmetric(
                              horizontal: 16, vertical: 6),
                          padding: const EdgeInsets.symmetric(
                              horizontal: 14, vertical: 10),
                          decoration: BoxDecoration(
                              color: const Color(0xEE49354D),
                              borderRadius: BorderRadius.circular(20),
                              border:
                                  Border.all(color: const Color(0xFFF6D58C))),
                          child: Row(children: [
                            const Icon(Icons.diamond_rounded,
                                color: Color(0xFFF6D58C)),
                            const SizedBox(width: 10),
                            Expanded(
                                child: Text(
                                    (vipArrival!['count'] ?? 1) > 1
                                        ? '${vipArrival!['count']} VIP guests joined'
                                        : '${vipArrival!['name']} · VIP guest joined',
                                    style: const TextStyle(
                                        fontWeight: FontWeight.w700,
                                        fontSize: 13)))
                          ])),
                    Expanded(
                        child: LayoutBuilder(
                            builder: (c, size) => Stack(children: [
                                  if (connecting)
                                    const Center(
                                        child: CircularProgressIndicator()),
                                  if (!connecting && !online)
                                    Center(
                                        child: Container(
                                            margin: const EdgeInsets.all(24),
                                            padding: const EdgeInsets.all(24),
                                            decoration: BoxDecoration(
                                                color: const Color(0xE6221C2E),
                                                borderRadius:
                                                    BorderRadius.circular(24)),
                                            child: Column(
                                                mainAxisSize: MainAxisSize.min,
                                                children: [
                                                  const Icon(
                                                      Icons.sensors_off_rounded,
                                                      size: 36),
                                                  const SizedBox(height: 12),
                                                  Text(
                                                      error ??
                                                          (ended
                                                              ? 'This live has ended.'
                                                              : 'The connection was interrupted.'),
                                                      textAlign:
                                                          TextAlign.center),
                                                  const SizedBox(height: 16),
                                                  if (!ended)
                                                    FilledButton(
                                                        onPressed: connecting
                                                            ? null
                                                            : () async {
                                                                await room
                                                                    .disconnect();
                                                                connect();
                                                              },
                                                        child: const Text(
                                                            'Reconnect'))
                                                ]))),
                                  if (online && tracks.isEmpty)
                                    const Center(
                                        child: Text('The host’s camera is off',
                                            style: TextStyle(
                                                color: Colors.white70))),
                                  if (online && size.maxHeight > 180)
                                    Positioned(
                                        top: 12,
                                        right: 12,
                                        width: 160,
                                        child: IgnorePointer(
                                            child: Column(children: [
                                          for (final e in feed.take(3))
                                            Container(
                                                margin: const EdgeInsets.only(
                                                    bottom: 6),
                                                padding:
                                                    const EdgeInsets.symmetric(
                                                        horizontal: 10,
                                                        vertical: 8),
                                                decoration: BoxDecoration(
                                                    color:
                                                        const Color(0xB3292035),
                                                    borderRadius:
                                                        BorderRadius.circular(
                                                            18),
                                                    border: Border.all(
                                                        color: const Color(
                                                            0x44F6D58C))),
                                                child: Row(children: [
                                                  Text(
                                                      giftSymbol(
                                                          '${e['gift']?['gift_name']}'),
                                                      style: const TextStyle(
                                                          fontSize: 24)),
                                                  const SizedBox(width: 6),
                                                  Expanded(
                                                      child: Column(
                                                          crossAxisAlignment:
                                                              CrossAxisAlignment
                                                                  .start,
                                                          children: [
                                                        Text('${e['name']}',
                                                            maxLines: 1,
                                                            overflow:
                                                                TextOverflow
                                                                    .ellipsis,
                                                            style: const TextStyle(
                                                                fontSize: 11,
                                                                fontWeight:
                                                                    FontWeight
                                                                        .w700)),
                                                        Text(
                                                            '${e['gift']?['coins']} coins',
                                                            style: const TextStyle(
                                                                fontSize: 10,
                                                                color: Color(
                                                                    0xFFF6D58C)))
                                                      ]))
                                                ]))
                                        ]))),
                                  if (online && size.maxHeight > 140)
                                    Positioned(
                                        left: 16,
                                        right: 76,
                                        bottom: 8,
                                        child: ConstrainedBox(
                                            constraints: BoxConstraints(
                                                maxHeight:
                                                    size.maxHeight * .72),
                                            child: ClipRect(
                                                child: SingleChildScrollView(
                                                    reverse: true,
                                                    physics:
                                                        const NeverScrollableScrollPhysics(),
                                                    child: LiveCommentsOverlay(
                                                        comments: comments,
                                                        moderate: host
                                                            ? moderation
                                                            : null))))),
                                  if (celebration != null &&
                                      online &&
                                      size.maxHeight > 240)
                                    Center(
                                        child: IgnorePointer(
                                            child: GiftCelebration(
                                                event: celebration!))),
                                ]))),
                    if (host && !ended)
                      SingleChildScrollView(
                          scrollDirection: Axis.horizontal,
                          child: Row(children: [
                            IconButton(
                                tooltip: 'Microphone',
                                onPressed: online ? () => camera('mic') : null,
                                icon: Icon(room.localParticipant
                                            ?.isMicrophoneEnabled() ==
                                        true
                                    ? Icons.mic
                                    : Icons.mic_off)),
                            IconButton(
                                tooltip: 'Camera',
                                onPressed:
                                    online ? () => camera('camera') : null,
                                icon: Icon(
                                    room.localParticipant?.isCameraEnabled() ==
                                            true
                                        ? Icons.videocam
                                        : Icons.videocam_off)),
                            IconButton(
                                tooltip: 'Flip camera',
                                onPressed:
                                    online ? () => camera('flip camera') : null,
                                icon: const Icon(Icons.cameraswitch_outlined)),
                            IconButton(
                                tooltip: commentsEnabled
                                    ? 'Pause comments'
                                    : 'Enable comments',
                                onPressed: online
                                    ? () => action('moderate', {
                                          'action': 'comments',
                                          'enabled': !commentsEnabled
                                        })
                                    : null,
                                icon: Icon(commentsEnabled
                                    ? Icons.chat_bubble_outline
                                    : Icons.comments_disabled_outlined)),
                            IconButton(
                                tooltip: showViewerCount
                                    ? 'Hide viewer count'
                                    : 'Show viewer count',
                                onPressed: online
                                    ? () => action('moderate', {
                                          'action': 'audience',
                                          'enabled': !showViewerCount
                                        })
                                    : null,
                                icon: Icon(showViewerCount
                                    ? Icons.visibility_outlined
                                    : Icons.visibility_off_outlined)),
                            IconButton(
                                tooltip: vipSoundEnabled
                                    ? 'Mute VIP arrival alerts'
                                    : 'Enable VIP arrival alerts',
                                onPressed: () {
                                  setState(
                                      () => vipSoundEnabled = !vipSoundEnabled);
                                  SessionManager.instance.storage.write(
                                      'vip_arrival_sound', vipSoundEnabled);
                                },
                                icon: Icon(vipSoundEnabled
                                    ? Icons.notifications_active_outlined
                                    : Icons.notifications_off_outlined)),
                            TextButton.icon(
                                onPressed: online ? requestQueue : null,
                                icon: const Icon(
                                    Icons.playlist_add_check_rounded),
                                label: Text(
                                    'Requests${pending > 0 ? ' · $pending' : ''}'))
                          ])),
                    if (!host &&
                        !ended &&
                        MediaQuery.viewInsetsOf(context).bottom == 0)
                      QuickGiftShelf(
                          gifts: gifts,
                          wallet: wallet,
                          enabled: online && !gifting && !pickingGift,
                          onGift: (g) => pickGift(initialGift: g),
                          addCoins: () =>
                              Get.to(() => const AccountWalletScreen())),
                    if (!host && !ended)
                      Padding(
                          padding: const EdgeInsets.symmetric(horizontal: 16),
                          child: Row(children: [
                            Expanded(
                                child: OutlinedButton(
                                    onPressed:
                                        online && !gifting && !pickingGift
                                            ? () => pickGift(request: true)
                                            : null,
                                    child: const Text('Request', maxLines: 1))),
                            const SizedBox(width: 10),
                            Expanded(
                                child: FilledButton.icon(
                                    onPressed:
                                        online && !gifting && !pickingGift
                                            ? pickGift
                                            : null,
                                    icon:
                                        const Icon(Icons.card_giftcard_rounded),
                                    label:
                                        Text(gifting ? 'Sending…' : 'Gift'))),
                            IconButton(
                                tooltip: 'Your requests',
                                onPressed: online ? requestQueue : null,
                                icon: const Icon(
                                    Icons.playlist_add_check_rounded))
                          ])),
                    if (!ended)
                      Padding(
                          padding: const EdgeInsets.fromLTRB(16, 8, 8, 8),
                          child: Row(children: [
                            Expanded(
                                child: TextField(
                                    controller: comment,
                                    enabled:
                                        online && commentsEnabled && !chatMuted,
                                    maxLength: 240,
                                    textInputAction: TextInputAction.send,
                                    onSubmitted: (_) => sendComment(),
                                    decoration: InputDecoration(
                                        counterText: '',
                                        hintText: chatMuted
                                            ? 'Comments muted'
                                            : commentsEnabled
                                                ? 'Say something…'
                                                : 'Comments paused',
                                        isDense: true,
                                        filled: true,
                                        fillColor: const Color(0xA0282333),
                                        border: OutlineInputBorder(
                                            borderRadius:
                                                BorderRadius.circular(28),
                                            borderSide: BorderSide.none)))),
                            IconButton(
                                tooltip: 'Send comment',
                                onPressed: online &&
                                        commentsEnabled &&
                                        !chatMuted &&
                                        !sending
                                    ? sendComment
                                    : null,
                                icon: const Icon(Icons.send_rounded))
                          ])),
                  ])),
                ]))));
  }

  Widget _pill(IconData icon, String label, VoidCallback tap) => InkWell(
      onTap: tap,
      borderRadius: BorderRadius.circular(20),
      child: Padding(
          padding: const EdgeInsets.symmetric(vertical: 8, horizontal: 10),
          child: Row(mainAxisSize: MainAxisSize.min, children: [
            Icon(icon, size: 16, color: const Color(0xFFF6D58C)),
            const SizedBox(width: 6),
            Text(label,
                style: const TextStyle(color: Color(0xFFF6D58C), fontSize: 12))
          ])));
}
