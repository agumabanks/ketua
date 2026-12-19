import 'dart:async';
import 'package:ketua_ui/common/event_cover.dart';
import 'package:ketua_ui/common/event_countdown.dart';
import 'package:ketua_ui/common/button/app_back_button.dart';
import 'package:ketua_ui/screen/commerce/commerce_api.dart';
import 'package:ketua_ui/common/ketua_copy.dart';
import 'package:flutter/material.dart';
import 'package:ketua_ui/service/session_manager.dart';
import 'package:ketua_ui/api_provider/api_provider.dart';
import 'package:ketua_ui/utils/color_res.dart';

class ExperiencesScreen extends StatefulWidget {
  final String? category;
  final bool ticketsOnly;
  final bool tonight;
  final bool embedded, active;
  final Future<Map<String, dynamic>> Function()? eventLoader, ticketLoader;
  const ExperiencesScreen(
      {super.key,
      this.category,
      this.ticketsOnly = false,
      this.tonight = false,
      this.embedded = false,
      this.active = true,
      this.eventLoader,
      this.ticketLoader});
  @override
  State<ExperiencesScreen> createState() => _ExperiencesState();
}

class _ExperiencesState extends State<ExperiencesScreen>
    with WidgetsBindingObserver {
  Timer? refreshTimer;
  Future<void>? loadingRequest;
  List<Map<String, dynamic>> _events = [], _tickets = [];
  bool _loading = true, _failed = false, _saved = false;
  int? _busy;
  Duration serverOffset = Duration.zero;
  final Map<int, String> purchaseKeys = {};
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    if (widget.active) restore();
    refreshTimer = Timer.periodic(const Duration(seconds: 15), (_) {
      if (widget.active &&
          _busy == null &&
          WidgetsBinding.instance.lifecycleState == AppLifecycleState.resumed &&
          ModalRoute.of(context)?.isCurrent == true) _load();
    });
  }

  @override
  void dispose() {
    refreshTimer?.cancel();
    WidgetsBinding.instance.removeObserver(this);
    super.dispose();
  }

  @override
  void didUpdateWidget(ExperiencesScreen old) {
    super.didUpdateWidget(old);
    if (widget.active && !old.active) _load();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed && widget.active) _load();
  }

  Future<void> restore() async {
    if (!widget.ticketsOnly) {
      final cached = await SessionManager.instance
          .readSnapshot('events_${widget.category ?? "all"}_${widget.tonight}');
      if (!mounted) return;
      if (cached != null)
        setState(() {
          _events = List<Map<String, dynamic>>.from(cached['data'] ?? [])
              .where((e) => e['private'] != true && e['private'] != 1)
              .toList();
          _loading = false;
          _saved = true;
        });
    }
    await _load();
  }

  Future<void> _load() => loadingRequest ??=
      fetchExperiences().whenComplete(() => loadingRequest = null);
  Future<void> fetchExperiences() async {
    final owner = SessionManager.instance.getUserID();
    try {
      final r = await Future.wait([
        widget.ticketsOnly
            ? Future.value(<String, dynamic>{'status': true, 'data': []})
            : widget.eventLoader?.call() ??
                ApiProvider().experiences(
                    category: widget.category, tonight: widget.tonight),
        widget.ticketLoader?.call() ?? ApiProvider().experienceTickets()
      ]).timeout(const Duration(seconds: 15));
      if (!mounted || owner != SessionManager.instance.getUserID()) return;
      if (r.any((x) => x['status'] != true)) throw StateError('Unavailable');
      if (mounted)
        setState(() {
          _events = List<Map<String, dynamic>>.from(r[0]['data'] ?? []);
          final server = DateTime.tryParse('${r[0]['server_now']}');
          if (server != null) serverOffset = server.difference(DateTime.now());
          _tickets = List<Map<String, dynamic>>.from(r[1]['data'] ?? []);
          _loading = false;
          _failed = false;
          _saved = false;
        });
      await SessionManager.instance.writeSnapshot(
          'events_${widget.category ?? "all"}_${widget.tonight}', {
        'data': _events
            .where((e) => e['private'] != true && e['private'] != 1)
            .toList()
      });
    } catch (_) {
      if (mounted)
        setState(() {
          _loading = false;
          _failed = true;
        });
    }
  }

  String _price(Map<String, dynamic> e) {
    final amount = num.tryParse('${e['amount_minor']}') ?? 0;
    final decimals = int.tryParse('${e['decimals']}') ?? 0;
    final scale = decimals == 0
        ? 1
        : decimals == 2
            ? 100
            : decimals == 3
                ? 1000
                : decimals == 4
                    ? 10000
                    : 10;
    return amount == 0
        ? KetuaCopy.text(context, 'Free')
        : '${e['currency_code']} ${(amount / scale).toStringAsFixed(decimals)}';
  }

  Future<void> _reserve(Map<String, dynamic> e) async {
    if (_busy != null) return;
    if ((e['amount_minor'] as num) > 0) {
      setState(() => _busy = e['id']);
      final ok = await confirmAccountPurchase(context,
          title: 'Ticket · ${e['title']}',
          kind: 'ticket',
          itemId: '${e['id']}',
          currency: e['currency_code'],
          amount: e['amount_minor'],
          idempotencyKey: purchaseKeys.putIfAbsent(e['id'], purchaseKey));
      if (ok) {
        purchaseKeys.remove(e['id']);
        await _load();
      }
      if (mounted) setState(() => _busy = null);
      return;
    }
    final ok = await showDialog<bool>(
        context: context,
        builder: (context) => AlertDialog(
                title: Text(KetuaCopy.text(context, 'Reserve your place?')),
                content: Text('${e['title']} · ${_price(e)}'),
                actions: [
                  TextButton(
                      onPressed: () => Navigator.pop(context, false),
                      child: Text(KetuaCopy.text(context, 'Cancel'))),
                  FilledButton(
                      onPressed: () => Navigator.pop(context, true),
                      child: Text(KetuaCopy.text(context, 'Reserve')))
                ]));
    if (ok != true || !mounted) return;
    setState(() => _busy = e['id'] as int);
    try {
      final r = await ApiProvider()
          .reserveExperience(e['id'] as int)
          .timeout(const Duration(seconds: 15));
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(
          content: Text(r['status'] == true
              ? 'Your ticket is confirmed.'
              : '${r['message'] ?? 'Unable to reserve'}')));
      if (r['status'] == true) await _load();
    } catch (_) {
      if (mounted)
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(
            content: Text(
                KetuaCopy.text(context, 'Check My tickets before retrying.'))));
    } finally {
      if (mounted) setState(() => _busy = null);
    }
  }

  Future<void> _cancelTicket(Map<String, dynamic> ticket) async {
    final yes = await showDialog<bool>(
        context: context,
        builder: (c) => AlertDialog(
                title: const Text('Cancel this ticket?'),
                content: const Text(
                    'Any eligible payment returns to your KETUA wallet. Used tickets or events that have started need support review.'),
                actions: [
                  TextButton(
                      onPressed: () => Navigator.pop(c, false),
                      child: const Text('Keep ticket')),
                  FilledButton(
                      onPressed: () => Navigator.pop(c, true),
                      child: const Text('Cancel ticket'))
                ]));
    if (yes != true || !mounted) return;
    setState(() => _busy = ticket['experience_id']);
    try {
      final result = await commerceRequest('experiences/tickets/cancel',
          body: {'id': ticket['id']});
      if (result['status'] != true) throw StateError('${result['message']}');
      await _load();
    } catch (error) {
      if (mounted)
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text('$error')));
    } finally {
      if (mounted) setState(() => _busy = null);
    }
  }

  String _ticketStatus(Map<String, dynamic> ticket) =>
      switch (ticket['status']) {
        'confirmed' => 'Confirmed',
        'cancelled' => 'Cancelled',
        'refunded' => 'Refunded',
        _ => 'Pending',
      };

  String _ticketDate(Map<String, dynamic> ticket) {
    final date = DateTime.tryParse('${ticket['starts_at']}')?.toLocal();
    if (date == null) return '';
    final labels = MaterialLocalizations.of(context);
    return '${labels.formatMediumDate(date)} · ${labels.formatTimeOfDay(TimeOfDay.fromDateTime(date))}';
  }

  Future<void> _showTicket(Map<String, dynamic> ticket) => showDialog<void>(
        context: context,
        builder: (c) => AlertDialog(
          title: Text('${ticket['title'] ?? 'Your ticket'}'),
          content: SingleChildScrollView(
              child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(_ticketStatus(ticket)),
              if (_ticketDate(ticket).isNotEmpty) Text(_ticketDate(ticket)),
              if ('${ticket['venue'] ?? ''}'.trim().isNotEmpty)
                Text('${ticket['venue']}'),
              const SizedBox(height: 20),
              const Text('Ticket code'),
              const SizedBox(height: 8),
              SelectableText('${ticket['ticket_code']}'),
            ],
          )),
          actions: [
            TextButton(
                onPressed: () => Navigator.pop(c), child: const Text('Done'))
          ],
        ),
      );

  @override
  Widget build(BuildContext context) => Scaffold(
      backgroundColor: ColorRes.bgDark,
      appBar: widget.embedded
          ? null
          : AppBar(
              leading: const AppBackButton(),
              title: Text(KetuaCopy.text(
                  context,
                  widget.ticketsOnly
                      ? 'My tickets'
                      : widget.category == 'party'
                          ? 'Parties'
                          : widget.category == 'live'
                              ? 'Live events'
                              : 'Experiences'))),
      body: RefreshIndicator(
          onRefresh: _load,
          child: ListView(
              physics: const AlwaysScrollableScrollPhysics(),
              padding: EdgeInsets.fromLTRB(
                  20, 16, 20, 24 + MediaQuery.paddingOf(context).bottom),
              children: [
                if (!widget.ticketsOnly || widget.embedded)
                  Text(
                      KetuaCopy.text(context,
                          widget.ticketsOnly ? 'My tickets' : 'Make it a plan'),
                      style: const TextStyle(
                          fontSize: 26, fontWeight: FontWeight.w800)),
                const SizedBox(height: 20),
                if (_saved)
                  Padding(
                      padding: const EdgeInsets.only(bottom: 16),
                      child: Text(
                          'Saved experiences · availability and prices checked at checkout',
                          style: const TextStyle(
                              color: ColorRes.textSecondaryDark))),
                if (_loading) const Center(child: CircularProgressIndicator()),
                if (_failed)
                  TextButton(
                      onPressed: _load,
                      child: Text(KetuaCopy.text(
                          context, 'Unable to load experiences. Retry'))),
                if (!widget.ticketsOnly &&
                    !_loading &&
                    !_failed &&
                    _events.isEmpty)
                  Text(KetuaCopy.text(context, 'New events are on their way.')),
                ...(_events.where((e) {
                  final start =
                      DateTime.tryParse('${e['starts_at']}')?.toLocal();
                  final end = DateTime.tryParse('${e['ends_at']}')?.toLocal();
                  return !widget.ticketsOnly &&
                      start != null &&
                      end != null &&
                      end.isAfter(DateTime.now()) &&
                      true;
                })).map((e) {
                  final demo = e['is_demo'] == true || e['is_demo'] == 1;
                  final paid = (num.tryParse('${e['amount_minor']}') ?? 0) > 0;
                  final ticket = _tickets
                      .where((t) =>
                          t['experience_id'] == e['id'] &&
                          t['status'] == 'confirmed')
                      .firstOrNull;
                  final date =
                      DateTime.tryParse('${e['starts_at']}')?.toLocal();
                  return Container(
                      margin: const EdgeInsets.only(bottom: 18),
                      padding: const EdgeInsets.all(20),
                      decoration: BoxDecoration(
                          borderRadius: BorderRadius.circular(28),
                          gradient: const LinearGradient(colors: [
                            Color(0xFF30203D),
                            ColorRes.surfaceDark
                          ])),
                      child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Row(children: [
                              Icon(
                                  e['category'] == 'party'
                                      ? Icons.celebration_rounded
                                      : e['category'] == 'live'
                                          ? Icons.sensors_rounded
                                          : Icons.event_rounded,
                                  color: const Color(0xFFC684FF),
                                  size: 40),
                              const Spacer(),
                              Chip(
                                  label: Text(demo
                                      ? KetuaCopy.text(context, 'Preview')
                                      : _price(e)))
                            ]),
                            const SizedBox(height: 14),
                            ClipRRect(
                                borderRadius: BorderRadius.circular(20),
                                child: EventCover(
                                    kind: 'event',
                                    id: '${e['id']}',
                                    available: e['cover_available'] == true,
                                    height: 160)),
                            if (e['category'] == 'live' && date != null)
                              Padding(
                                  padding: const EdgeInsets.only(top: 12),
                                  child: EventCountdown(
                                      startsAt: date,
                                      serverOffset: serverOffset,
                                      vip: e['private'] == true ||
                                          e['private'] == 1)),
                            const SizedBox(height: 14),
                            Text('${e['title']}',
                                style: const TextStyle(
                                    fontSize: 23, fontWeight: FontWeight.w800)),
                            const SizedBox(height: 8),
                            Text('${e['description']}',
                                maxLines: 2,
                                overflow: TextOverflow.ellipsis,
                                style: const TextStyle(
                                    color: ColorRes.textSecondaryDark)),
                            const SizedBox(height: 16),
                            Text('${e['venue']}'),
                            if (!demo && date != null)
                              Text(
                                  '${date.day}/${date.month}/${date.year} · ${date.hour}:${date.minute.toString().padLeft(2, '0')}'),
                            const SizedBox(height: 12),
                            Text('${_price(e)} · ${e['remaining']} places',
                                style: const TextStyle(
                                    fontWeight: FontWeight.w700)),
                            const SizedBox(height: 14),
                            if (ticket != null)
                              SelectableText('Ticket: ${ticket['ticket_code']}')
                            else
                              SizedBox(
                                  width: double.infinity,
                                  child: FilledButton(
                                      onPressed: demo ||
                                              (DateTime.tryParse(
                                                          '${e['starts_at']}')
                                                      ?.isBefore(
                                                          DateTime.now()) ??
                                                  true) ||
                                              _busy != null ||
                                              (e['remaining'] ?? 0) == 0
                                          ? null
                                          : () => _reserve(e),
                                      child: Text(KetuaCopy.text(
                                          context,
                                          demo
                                              ? 'Preview · tickets unavailable'
                                              : paid
                                                  ? 'Buy ticket'
                                                  : _busy == e['id']
                                                      ? 'Reserving…'
                                                      : (e['remaining'] ?? 0) ==
                                                              0
                                                          ? 'Sold out'
                                                          : 'Reserve free ticket')))),
                          ]));
                }),
                if (!_loading &&
                    !_failed &&
                    widget.ticketsOnly &&
                    _tickets.isEmpty)
                  Padding(
                      padding: const EdgeInsets.all(20),
                      child: Text(KetuaCopy.text(context,
                          'Your confirmed tickets will appear here.'))),
                if (_tickets.isNotEmpty) ...[
                  if (!widget.ticketsOnly)
                    Text(KetuaCopy.text(context, 'My tickets'),
                        style: const TextStyle(
                            fontSize: 22, fontWeight: FontWeight.w800)),
                  ..._tickets.map((t) => Card(
                      child: ListTile(
                          onTap: () => _showTicket(t),
                          title: Text('${t['title'] ?? 'Your ticket'}',
                              maxLines: 2,
                              overflow: TextOverflow.ellipsis,
                              style:
                                  const TextStyle(fontWeight: FontWeight.w700)),
                          subtitle: Text([_ticketStatus(t), _ticketDate(t)]
                              .where((s) => s.isNotEmpty)
                              .join('\n')),
                          trailing: t['status'] == 'confirmed' &&
                                  t['checked_in_at'] == null &&
                                  (DateTime.tryParse('${t['starts_at']}')
                                          ?.isAfter(DateTime.now()) ??
                                      false)
                              ? IconButton(
                                  tooltip: 'Cancel ticket',
                                  icon: const Icon(Icons.cancel_outlined),
                                  onPressed: _busy != null
                                      ? null
                                      : () => _cancelTicket(t))
                              : const Icon(Icons.chevron_right_rounded))))
                ],
              ])));
}
