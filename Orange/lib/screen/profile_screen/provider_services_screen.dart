import 'dart:io';
import 'package:image_picker/image_picker.dart';
import 'package:ketua_ui/service/event_cover_service.dart';
import 'package:ketua_ui/common/event_countdown.dart';
import 'package:ketua_ui/screen/self_hosted_live/live_stage_screen.dart';
import 'package:ketua_ui/screen/commerce/ugx_amount_formatter.dart';
import 'package:ketua_ui/common/button/app_back_button.dart';
import 'package:ketua_ui/common/ketua_surfaces.dart';
import 'package:ketua_ui/service/page_data_cache.dart';
import 'package:ketua_ui/screen/profile_screen/earnings_withdrawal_screen.dart';
import 'package:ketua_ui/screen/self_hosted_live/live_rooms_screen.dart';
import 'package:flutter/material.dart';
import 'package:ketua_ui/screen/commerce/commerce_api.dart';
import 'package:ketua_ui/screen/explore_screen/places_screen.dart';

class ProviderServicesScreen extends StatefulWidget {
  final String? serviceCategory;
  final Future<Map<String, dynamic>> Function()? loader;
  const ProviderServicesScreen({super.key, this.serviceCategory, this.loader});
  @override
  State<ProviderServicesScreen> createState() => _ProviderServicesState();
}

class _ProviderServicesState extends State<ProviderServicesScreen> {
  List<dynamic> places = [], events = [], slots = [], bookings = [];
  String? error;
  bool loading = true, busy = false;
  bool _fetching = false;
  int section = 0;
  @override
  void initState() {
    super.initState();
    load();
  }

  Future<void> load({bool refresh = false}) async {
    if (_fetching) return;
    _fetching = true;
    try {
      final r = await (widget.loader?.call() ??
          PageDataCache.instance.load('my_services', () async {
            final values = await Future.wait([
              'places/mine',
              'experiences/mine',
              'places/availability',
              'places/owner-reservations'
            ].map((path) => commerceRequest(path)))
                .timeout(const Duration(seconds: 15));
            if (values.any((v) => v['status'] != true))
              throw StateError('Unavailable');
            return {
              'status': true,
              'places': values[0]['data'] ?? [],
              'events': values[1]['data'] ?? [],
              'slots': values[2]['data'] ?? [],
              'bookings': values[3]['data'] ?? []
            };
          }, refresh: refresh));
      if (r['status'] != true) throw StateError('Unavailable');
      if (!mounted) return;
      setState(() {
        final placeCategory = {
          'airstay': 'stay',
          'spa': 'spa',
          'date_venues': 'date'
        }[widget.serviceCategory];
        final eventCategory = {
          'events': 'event',
          'parties': 'party',
          'live_host': 'live'
        }[widget.serviceCategory];
        places = (r['places'] as List? ?? [])
            .where((p) =>
                widget.serviceCategory == null ||
                p['category'] == placeCategory)
            .toList();
        events = (r['events'] as List? ?? [])
            .where((e) =>
                widget.serviceCategory == null ||
                e['category'] == eventCategory)
            .toList();
        slots = r['slots'] ?? [];
        bookings = r['bookings'] ?? [];
        error = null;
      });
    } catch (_) {
      if (mounted)
        setState(() => error = 'Couldn’t refresh your services. Retry.');
    } finally {
      _fetching = false;
      if (mounted) setState(() => loading = false);
    }
  }

  Future<void> open(Widget page) async {
    await Navigator.push(
        context, MaterialPageRoute<bool>(builder: (_) => page));
    if (mounted) await load(refresh: true);
  }

  Future<void> change(
      String path, Map<String, dynamic> body, String title) async {
    if (busy) return;
    final yes = await showDialog<bool>(
        context: context,
        builder: (c) => AlertDialog(
                title: Text(title),
                content: const Text(
                    'Existing bookings and issued tickets must be resolved before changing their availability.'),
                actions: [
                  TextButton(
                      onPressed: () => Navigator.pop(c, false),
                      child: const Text('Go back')),
                  FilledButton(
                      onPressed: () => Navigator.pop(c, true),
                      child: const Text('Confirm'))
                ]));
    if (yes != true || !mounted) return;
    setState(() => busy = true);
    try {
      final result = await commerceRequest(path, body: body);
      if (result['status'] != true) throw StateError('${result['message']}');
      await load(refresh: true);
    } catch (e) {
      if (mounted) setState(() => error = '$e');
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  bool published(dynamic value) => value == true || value == 1;
  Widget _state(String status, bool visible) => StatusPill(
      visible
          ? 'Live'
          : {
                'pending': 'In review',
                'rejected': 'Needs changes',
                'approved': 'Approved',
                'suspended': 'Paused'
              }[status] ??
              status,
      color: visible ? const Color(0xFFA8D5B4) : warmGold);
  Future<void> _add() async {
    final choice = await showModalBottomSheet<String>(
        context: context,
        showDragHandle: true,
        builder: (c) => SafeArea(
                child: Column(mainAxisSize: MainAxisSize.min, children: [
              const ListTile(
                  title: Text('Add service',
                      style: TextStyle(
                          fontSize: 22, fontWeight: FontWeight.w700))),
              if (widget.serviceCategory == null ||
                  ['airstay', 'spa', 'date_venues']
                      .contains(widget.serviceCategory))
                ListTile(
                    leading: const Icon(Icons.storefront_outlined),
                    title: const Text('Add a place'),
                    subtitle: const Text('Stays, venues & spa'),
                    trailing: const Icon(Icons.arrow_forward_rounded),
                    onTap: () => Navigator.pop(c, 'place')),
              if (widget.serviceCategory == null ||
                  ['events', 'parties', 'live_host']
                      .contains(widget.serviceCategory))
                ListTile(
                    leading: const Icon(Icons.confirmation_number_outlined),
                    title: const Text('Create an event'),
                    subtitle: const Text('Tickets & guest lists'),
                    trailing: const Icon(Icons.arrow_forward_rounded),
                    onTap: () => Navigator.pop(c, 'event')),
              if (widget.serviceCategory == null ||
                  widget.serviceCategory == 'live_host')
                ListTile(
                    leading: const Icon(Icons.sensors_rounded),
                    title: const Text('Go live'),
                    subtitle: const Text('Free, ticketed or VIP'),
                    trailing: const Icon(Icons.arrow_forward_rounded),
                    onTap: () => Navigator.pop(c, 'live')),
              const SizedBox(height: 20),
            ])));
    if (!mounted) return;
    if (choice == 'place')
      await open(ListingRequestScreen(
          initialCategory: {
                'airstay': 'stay',
                'spa': 'spa',
                'date_venues': 'date'
              }[widget.serviceCategory] ??
              'stay'));
    if (choice == 'event')
      await open(ProviderEventForm(
          initialCategory: {
                'events': 'event',
                'parties': 'party',
                'live_host': 'live'
              }[widget.serviceCategory] ??
              'event'));
    if (choice == 'live') await open(const LiveRoomsScreen());
  }

  @override
  Widget build(BuildContext context) {
    final live = places.where((p) => published(p['published'])).length +
        events.where((e) => published(e['published'])).length;
    return Scaffold(
        appBar: AppBar(
            leading: const AppBackButton(),
            title: const Text('Services'),
            actions: [
              IconButton(
                  tooltip: 'Earnings',
                  onPressed: () =>
                      open(const EarningsWithdrawalScreen(showBalance: true)),
                  icon: const Icon(Icons.account_balance_wallet_outlined))
            ]),
        body: RefreshIndicator(
            onRefresh: () => load(refresh: true),
            child: ListView(
                physics: const AlwaysScrollableScrollPhysics(),
                padding: const EdgeInsets.fromLTRB(20, 8, 20, 30),
                children: [
                  SurfaceCard(
                      tint: const Color(0xFF242131),
                      child: Row(children: [
                        for (final item in [
                          ('$live', 'Published'),
                          ('${places.length + events.length}', 'Listings'),
                          ('${bookings.length}', 'Bookings')
                        ])
                          Expanded(
                              child: Column(children: [
                            Text(item.$1,
                                style: const TextStyle(
                                    fontSize: 27,
                                    fontWeight: FontWeight.w800,
                                    color: warmGold)),
                            const SizedBox(height: 5),
                            Text(item.$2,
                                style: const TextStyle(
                                    fontSize: 11, color: Colors.white60))
                          ]))
                      ])),
                  const SizedBox(height: 18),
                  FilledButton.icon(
                      onPressed: busy ? null : _add,
                      icon: const Icon(Icons.add_rounded, size: 18),
                      label: const Text('Add service')),
                  const SizedBox(height: 18),
                  SegmentedButton<int>(
                      segments: const [
                        ButtonSegment(
                            value: 0,
                            label: Text('Listings'),
                            icon: Icon(Icons.grid_view_rounded, size: 16)),
                        ButtonSegment(
                            value: 1,
                            label: Text('Bookings'),
                            icon: Icon(Icons.calendar_month_outlined, size: 16))
                      ],
                      selected: {
                        section
                      },
                      onSelectionChanged: (v) =>
                          setState(() => section = v.first)),
                  if (loading)
                    const Padding(
                        padding: EdgeInsets.only(top: 20),
                        child: LinearProgressIndicator(minHeight: 2)),
                  if (error != null)
                    TextButton.icon(
                        onPressed: () => load(refresh: true),
                        icon: const Icon(Icons.refresh),
                        label: Text(error!)),
                  if (section == 1) ...[
                    if (bookings.isEmpty && !loading)
                      const EmptyPanel(
                          icon: Icons.calendar_month_outlined,
                          title: 'No bookings yet',
                          subtitle: 'New booking requests appear here.'),
                    for (final b in bookings)
                      Padding(
                          padding: const EdgeInsets.only(top: 14),
                          child: SurfaceCard(
                              child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                Row(children: [
                                  Expanded(
                                      child: Text('${b['title']}',
                                          style: const TextStyle(
                                              fontSize: 17,
                                              fontWeight: FontWeight.w700))),
                                  _state('${b['status']}', false)
                                ]),
                                const SizedBox(height: 12),
                                Text(
                                    '${localServiceTime(b['starts_at'])} → ${localServiceTime(b['ends_at'])}',
                                    style: const TextStyle(
                                        fontSize: 12, color: Colors.white60)),
                                const SizedBox(height: 10),
                                if (b['total_minor'] != null)
                                  Padding(
                                      padding:
                                          const EdgeInsets.only(bottom: 10),
                                      child: Text(
                                          placeMoney(
                                              num.parse('${b['total_minor']}'),
                                              '${b['currency_code']}'),
                                          style: const TextStyle(
                                              fontWeight: FontWeight.w700))),
                                StatusPill(
                                    '${b['payment_status'] ?? 'unpaid'} · ${b['quantity']} ${b['category'] == 'stay' ? 'room' : 'guest'}${b['quantity'] == 1 ? '' : 's'}',
                                    icon: Icons.receipt_long_outlined),
                                if ('${b['review_note'] ?? ''}'.isNotEmpty)
                                  Padding(
                                      padding: const EdgeInsets.only(top: 10),
                                      child: Text('${b['review_note']}',
                                          style:
                                              const TextStyle(fontSize: 12))),
                              ]))),
                  ] else ...[
                    if (places.isEmpty && events.isEmpty && !loading)
                      const EmptyPanel(
                          icon: Icons.storefront_outlined,
                          title: 'Add your first service',
                          subtitle:
                              'Create a place, an event or a live experience.'),
                    if (places.isNotEmpty)
                      const SectionHeading('Places & availability'),
                    for (final p in places)
                      Padding(
                          padding: const EdgeInsets.only(bottom: 14),
                          child: SurfaceCard(
                              child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                Row(children: [
                                  const Icon(Icons.storefront_outlined,
                                      color: warmGold),
                                  const SizedBox(width: 10),
                                  Expanded(
                                      child: Text('${p['title']}',
                                          style: const TextStyle(
                                              fontSize: 17,
                                              fontWeight: FontWeight.w700))),
                                  const SizedBox(width: 8),
                                  _state('${p['status']}',
                                      published(p['published']))
                                ]),
                                if ('${p['review_note'] ?? ''}'.isNotEmpty)
                                  Padding(
                                      padding: const EdgeInsets.only(top: 12),
                                      child: Text('${p['review_note']}',
                                          style: const TextStyle(
                                              color: Colors.white60,
                                              fontSize: 12))),
                                const SizedBox(height: 14),
                                Wrap(spacing: 8, runSpacing: 6, children: [
                                  OutlinedButton.icon(
                                      onPressed: busy
                                          ? null
                                          : () => open(ListingRequestScreen(
                                              place: Map<String, dynamic>.from(
                                                  p))),
                                      icon: const Icon(Icons.edit_outlined,
                                          size: 16),
                                      label: const Text('Edit')),
                                  OutlinedButton.icon(
                                      onPressed: busy
                                          ? null
                                          : () => open(ProviderAvailabilityForm(
                                              place: Map<String, dynamic>.from(
                                                  p))),
                                      icon: const Icon(
                                          Icons.calendar_today_outlined,
                                          size: 16),
                                      label: const Text('Availability')),
                                  PopupMenuButton<String>(
                                      tooltip: 'Offering actions',
                                      onSelected: (_) => change(
                                          'provider/withdraw',
                                          {'kind': 'place', 'id': p['id']},
                                          'Withdraw this place?'),
                                      itemBuilder: (_) => const [
                                            PopupMenuItem(
                                                value: 'withdraw',
                                                child: Text('Remove listing'))
                                          ]),
                                ]),
                                for (final slot in slots.where(
                                    (slot) => slot['listing_id'] == p['id']))
                                  ListTile(
                                      contentPadding: EdgeInsets.zero,
                                      dense: true,
                                      title: Text(
                                          localServiceTime(slot['starts_at']),
                                          style: const TextStyle(fontSize: 12)),
                                      subtitle: Text(
                                          '${slot['reserved']} / ${slot['capacity']} booked · ${published(slot['enabled']) ? 'Open' : 'Paused'}',
                                          style: const TextStyle(fontSize: 11)),
                                      trailing: PopupMenuButton<String>(
                                          enabled: !busy,
                                          onSelected: (action) {
                                            if (action == 'edit')
                                              open(ProviderAvailabilityForm(
                                                  place:
                                                      Map<String, dynamic>.from(
                                                          p),
                                                  slot:
                                                      Map<String, dynamic>.from(
                                                          slot)));
                                            else
                                              change(
                                                  'provider/availability',
                                                  {
                                                    'id': slot['id'],
                                                    'enabled': !published(
                                                        slot['enabled'])
                                                  },
                                                  'Change availability?');
                                          },
                                          itemBuilder: (_) => const [
                                                PopupMenuItem(
                                                    value: 'edit',
                                                    child: Text('Edit slot')),
                                                PopupMenuItem(
                                                    value: 'toggle',
                                                    child: Text('Open / pause'))
                                              ])),
                              ]))),
                    if (events.isNotEmpty)
                      const SectionHeading('Events & live experiences'),
                    for (final e in events)
                      Padding(
                          padding: const EdgeInsets.only(bottom: 14),
                          child: SurfaceCard(
                              child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                Row(children: [
                                  const Icon(Icons.confirmation_number_outlined,
                                      color: Color(0xFFA9B8FF)),
                                  const SizedBox(width: 10),
                                  Expanded(
                                      child: Text('${e['title']}',
                                          style: const TextStyle(
                                              fontSize: 17,
                                              fontWeight: FontWeight.w700))),
                                  const SizedBox(width: 8),
                                  _state('${e['review_status']}',
                                      published(e['published']))
                                ]),
                                const SizedBox(height: 12),
                                if (e['category'] == 'live' &&
                                    serverTime(e['starts_at']) != null)
                                  Padding(
                                      padding:
                                          const EdgeInsets.only(bottom: 10),
                                      child: EventCountdown(
                                          startsAt: serverTime(e['starts_at'])!,
                                          vip: e['private'] == true ||
                                              e['private'] == 1)),
                                Text(localServiceTime(e['starts_at']),
                                    style: const TextStyle(
                                        color: Colors.white60, fontSize: 12)),
                                if ('${e['review_note'] ?? ''}'.isNotEmpty)
                                  Padding(
                                      padding: const EdgeInsets.only(top: 10),
                                      child: Text('${e['review_note']}',
                                          style:
                                              const TextStyle(fontSize: 12))),
                                const SizedBox(height: 12),
                                Wrap(spacing: 10, children: [
                                  if (e['category'] == 'live' &&
                                      e['review_status'] == 'approved')
                                    FilledButton.icon(
                                        onPressed: busy
                                            ? null
                                            : () async {
                                                final r = await commerceRequest(
                                                    'live/rooms/create',
                                                    body: {
                                                      'experience_id': e['id'],
                                                      'title': e['title'],
                                                      'private': e['private'] ==
                                                              true ||
                                                          e['private'] == 1,
                                                      'amount_minor': 0
                                                    });
                                                if (r['status'] == true) {
                                                  PageDataCache.instance
                                                      .invalidate(
                                                          'live_catalog');
                                                  await open(LiveRoomScreen(
                                                      details: Map<String,
                                                              dynamic>.from(
                                                          r['data'])));
                                                } else if (mounted) {
                                                  ScaffoldMessenger.of(context)
                                                      .showSnackBar(SnackBar(
                                                          content: Text(
                                                              '${r['message'] ?? 'This event cannot start yet.'}')));
                                                }
                                              },
                                        icon:
                                            const Icon(Icons.videocam_outlined),
                                        label: Text(e['live_status'] == 'ended'
                                            ? 'Restart live'
                                            : e['live_status'] == 'open'
                                                ? 'Open your live'
                                                : 'Start live')),
                                  OutlinedButton.icon(
                                      onPressed: busy
                                          ? null
                                          : () => open(ProviderEventForm(
                                              event: Map<String, dynamic>.from(
                                                  e))),
                                      icon: const Icon(Icons.edit_outlined,
                                          size: 16),
                                      label: const Text('Edit event')),
                                  if (e['category'] == 'live' &&
                                      (e['private'] == true ||
                                          e['private'] == 1))
                                    OutlinedButton.icon(
                                        onPressed: busy
                                            ? null
                                            : () async {
                                                final user = await showDialog<
                                                        int>(
                                                    context: context,
                                                    builder: (_) =>
                                                        const InviteMemberDialog());
                                                if (user != null) {
                                                  final result =
                                                      await commerceRequest(
                                                          'experiences/invite',
                                                          body: {
                                                        'id': e['id'],
                                                        'user_id': user,
                                                        'invited': true
                                                      });
                                                  if (mounted)
                                                    ScaffoldMessenger.of(
                                                            context)
                                                        .showSnackBar(SnackBar(
                                                            content: Text(result[
                                                                        'status'] ==
                                                                    true
                                                                ? 'Guest invited.'
                                                                : '${result['message'] ?? 'Invitation unavailable.'}')));
                                                }
                                              },
                                        icon: const Icon(
                                            Icons.person_add_outlined),
                                        label: const Text('Invite guest')),
                                  TextButton(
                                      onPressed: busy
                                          ? null
                                          : () => change(
                                              'provider/withdraw',
                                              {'kind': 'event', 'id': e['id']},
                                              'Withdraw this event?'),
                                      child: const Text('Withdraw'))
                                ]),
                              ]))),
                  ],
                  const SizedBox(height: 12),
                  const Text('Listings are reviewed before publishing.',
                      textAlign: TextAlign.center,
                      style: TextStyle(fontSize: 11, color: Colors.white38)),
                ])));
  }
}

class ProviderEventForm extends StatefulWidget {
  final Map<String, dynamic>? event;
  final Future<Map<String, dynamic>> Function(Map<String, dynamic> body)?
      sender;
  final String initialCategory;
  final String? initialTitle, initialNote, liveRequestId;
  const ProviderEventForm(
      {super.key,
      this.event,
      this.sender,
      this.initialCategory = 'event',
      this.initialTitle,
      this.initialNote,
      this.liveRequestId});
  @override
  State<ProviderEventForm> createState() => _ProviderEventState();
}

class _ProviderEventState extends State<ProviderEventForm> {
  final fields = {
    for (final key in [
      'title',
      'description',
      'venue',
      'amount_minor',
      'capacity'
    ])
      key: TextEditingController()
  };
  final submission = SubmissionIdentity();
  String category = 'event';
  bool vip = false;
  XFile? cover;
  String? savedEventId;
  DateTime? start, end;
  bool busy = false;
  String? message;
  @override
  void initState() {
    super.initState();
    category = widget.initialCategory;
    fields['title']!.text = widget.initialTitle ?? '';
    fields['description']!.text = widget.initialNote ?? '';
    if (category == 'live') fields['venue']!.text = 'KETUA live';
    fields['amount_minor']!.text = '0';
    fields['capacity']!.text = '100';
    if (widget.event != null) {
      final e = widget.event!;
      category = '${e['category']}';
      vip = e['private'] == true || e['private'] == 1;
      for (final f in fields.entries) f.value.text = '${e[f.key] ?? ''}';
      start = serverTime(e['starts_at']);
      end = serverTime(e['ends_at']);
    }
  }

  @override
  void dispose() {
    for (final controller in fields.values) controller.dispose();
    super.dispose();
  }

  Future<void> pick(bool isStart) async {
    final date = await showDatePicker(
        context: context,
        initialDate: DateTime.now().add(const Duration(days: 1)),
        firstDate: DateTime.now(),
        lastDate: DateTime.now().add(const Duration(days: 730)));
    if (date == null || !mounted) return;
    final time = await showTimePicker(
        context: context, initialTime: const TimeOfDay(hour: 18, minute: 0));
    if (time == null || !mounted) return;
    setState(() {
      final value =
          DateTime(date.year, date.month, date.day, time.hour, time.minute);
      if (isStart)
        start = value;
      else
        end = value;
    });
  }

  Future<void> submit() async {
    if (category == 'live' &&
        vip &&
        (UgxAmountFormatter.parse(fields['amount_minor']!.text) ?? 0) < 1) {
      setState(() => message = 'Set a ticket price for your VIP event.');
      return;
    }
    if (start == null || end == null || !end!.isAfter(start!)) {
      setState(() => message = 'Choose valid start and end times.');
      return;
    }
    setState(() => busy = true);
    try {
      final payload = <String, dynamic>{
        if (widget.event != null) 'id': widget.event!['id'],
        for (final entry in fields.entries)
          entry.key: entry.key == 'amount_minor'
              ? '${UgxAmountFormatter.parse(entry.value.text) ?? 0}'
              : entry.value.text.trim(),
        'private': category == 'live' && vip,
        if (widget.liveRequestId != null)
          'live_request_id': widget.liveRequestId,
        'category': category,
        'currency_code': widget.event?['currency_code'] ?? 'UGX',
        'starts_at': start!.toUtc().toIso8601String(),
        'ends_at': end!.toUtc().toIso8601String()
      };
      final body = <String, dynamic>{
        ...payload,
        'request_key': submission.forPayload(payload)
      };
      final result = savedEventId != null
          ? <String, dynamic>{
              'status': true,
              'data': {'id': savedEventId}
            }
          : await (widget.sender?.call(body) ??
              commerceRequest('experiences/submit', body: body));
      if (result['status'] == true && cover != null) {
        savedEventId = '${result['data']['id']}';
        final uploaded = await uploadEventCover('event', savedEventId!, cover!);
        if (uploaded['status'] != true)
          throw StateError('Event saved. Retry to upload its cover.');
      }
      if (result['status'] == true && mounted) {
        Navigator.pop(context, true);
        return;
      }
      if (mounted)
        setState(() => message = result['status'] == true
            ? 'Submitted for administrator review.'
            : '${result['message'] ?? 'Check your information.'}');
    } catch (_) {
      if (mounted) setState(() => message = 'Unable to submit. Please retry.');
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
      appBar: AppBar(
          leading: const AppBackButton(), title: const Text('Add event')),
      body: ListView(padding: const EdgeInsets.all(20), children: [
        if (cover != null)
          ClipRRect(
              borderRadius: BorderRadius.circular(24),
              child: Image.file(File(cover!.path),
                  height: 170,
                  width: double.infinity,
                  fit: BoxFit.cover,
                  cacheWidth: 1000)),
        OutlinedButton.icon(
            onPressed: busy
                ? null
                : () async {
                    final f = await pickEventCover();
                    if (f != null && mounted) setState(() => cover = f);
                  },
            icon: const Icon(Icons.add_photo_alternate_outlined),
            label: Text(
                cover == null ? 'Add a cover photo' : 'Change cover photo')),
        const Text('Add a photo for your event.',
            style: TextStyle(fontSize: 12, color: Colors.white60)),
        const SizedBox(height: 16),
        const Text('Enter your event details.'),
        DropdownButtonFormField<String>(
            initialValue: category,
            items: const [
              DropdownMenuItem(value: 'event', child: Text('Events & tickets')),
              DropdownMenuItem(
                  value: 'party', child: Text('Parties & nightlife')),
              DropdownMenuItem(value: 'live', child: Text('Live event'))
            ],
            onChanged: busy ? null : (v) => setState(() => category = v!)),
        if (category == 'live')
          SwitchListTile(
              contentPadding: EdgeInsets.zero,
              title: const Text('VIP · paid entry'),
              value: vip,
              onChanged: busy ? null : (v) => setState(() => vip = v)),
        for (final entry in fields.entries)
          Padding(
              padding: const EdgeInsets.only(top: 16),
              child: TextField(
                  controller: entry.value,
                  inputFormatters: entry.key == 'amount_minor'
                      ? [UgxAmountFormatter()]
                      : null,
                  keyboardType: ['capacity', 'amount_minor'].contains(entry.key)
                      ? TextInputType.number
                      : TextInputType.text,
                  decoration: InputDecoration(
                      labelText: {
                            'amount_minor':
                                'Ticket price · ${widget.event?['currency_code'] == 'USD' ? 'USD cents' : widget.event?['currency_code'] ?? 'UGX'} (0 = free)',
                            'title': 'Event name',
                            'description': 'Description',
                            'venue': 'Venue',
                            'capacity': 'Number of tickets'
                          }[entry.key] ??
                          entry.key))),
        TextButton(
            onPressed: busy ? null : () => pick(true),
            child: Text(
                start == null ? 'Choose start date & time' : 'Starts: $start')),
        TextButton(
            onPressed: busy ? null : () => pick(false),
            child: Text(end == null ? 'Choose end date & time' : 'Ends: $end')),
        if (message != null) Text(message!),
        FilledButton(
            onPressed: busy ? null : submit,
            child: Text(busy ? 'Submitting…' : 'Submit for review'))
      ]));
}

class ProviderAvailabilityForm extends StatefulWidget {
  final Map<String, dynamic> place;
  final Map<String, dynamic>? slot;
  const ProviderAvailabilityForm({super.key, required this.place, this.slot});
  @override
  State<ProviderAvailabilityForm> createState() => _ProviderAvailabilityState();
}

class _ProviderAvailabilityState extends State<ProviderAvailabilityForm> {
  final submission = SubmissionIdentity();
  final price = TextEditingController(),
      capacity = TextEditingController(text: '1');
  DateTime? start, end;
  String? message;
  bool busy = false;
  @override
  void initState() {
    super.initState();
    price.text = '${widget.place['price_min']}';
    if (widget.slot != null) {
      final s = widget.slot!;
      price.text = '${s['amount_minor']}';
      capacity.text = '${s['capacity']}';
      start = serverTime(s['starts_at']);
      end = serverTime(s['ends_at']);
    }
  }

  @override
  void dispose() {
    price.dispose();
    capacity.dispose();
    super.dispose();
  }

  Future<void> pick(bool starts) async {
    final date = await showDatePicker(
        context: context,
        initialDate: DateTime.now().add(const Duration(days: 1)),
        firstDate: DateTime.now(),
        lastDate: DateTime.now().add(const Duration(days: 730)));
    if (date == null || !mounted) return;
    final time = await showTimePicker(
        context: context, initialTime: const TimeOfDay(hour: 14, minute: 0));
    if (time == null || !mounted) return;
    setState(() {
      final value =
          DateTime(date.year, date.month, date.day, time.hour, time.minute);
      if (starts) {
        start = value;
        if (widget.place['category'] == 'stay')
          end = value.add(const Duration(days: 1));
      } else
        end = value;
    });
  }

  Future<void> submit() async {
    if (start == null || end == null) {
      setState(() => message = 'Select start and end times.');
      return;
    }
    setState(() => busy = true);
    try {
      final payload = <String, dynamic>{
        if (widget.slot != null) 'id': widget.slot!['id'],
        'listing_id': widget.place['id'],
        'starts_at': start!.toUtc().toIso8601String(),
        'ends_at': end!.toUtc().toIso8601String(),
        'amount_minor': price.text,
        'capacity': capacity.text
      };
      final result = await commerceRequest('places/availability',
          body: {...payload, 'request_key': submission.forPayload(payload)});
      if (result['status'] == true && mounted) {
        Navigator.pop(context, true);
        return;
      }
      if (mounted)
        setState(() => message = result['status'] == true
            ? 'Availability added.'
            : '${result['message']}');
    } catch (_) {
      if (mounted)
        setState(() => message = 'Unable to save availability. Retry.');
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
      appBar: AppBar(
          leading: const AppBackButton(),
          title: Text('Availability · ${widget.place['title']}')),
      body: ListView(padding: const EdgeInsets.all(20), children: [
        const Text('Times are local. Booked slots stay protected.'),
        TextButton(
            onPressed: busy ? null : () => pick(true),
            child: Text(
                start == null ? 'Choose arrival / start' : 'Start: $start')),
        TextButton(
            onPressed: busy ? null : () => pick(false),
            child: Text(end == null ? 'Choose departure / end' : 'End: $end')),
        TextField(
            controller: price,
            keyboardType: TextInputType.number,
            decoration: InputDecoration(
                labelText:
                    'Price · ${widget.place['currency_code'] == 'USD' ? 'USD cents' : widget.place['currency_code']}')),
        TextField(
            controller: capacity,
            keyboardType: TextInputType.number,
            decoration:
                const InputDecoration(labelText: 'Capacity / rooms / units')),
        if (message != null) Text(message!),
        FilledButton(
            onPressed: busy ? null : submit,
            child: Text(busy ? 'Saving…' : 'Add availability'))
      ]));
}

DateTime? serverTime(dynamic value) {
  if (value == null) return null;
  final raw = '$value';
  return DateTime.tryParse(
          raw.contains('T') ? raw : '${raw.replaceFirst(' ', 'T')}Z')
      ?.toLocal();
}
