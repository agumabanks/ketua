import 'dart:async';
import 'package:ketua_ui/service/session_manager.dart';
import 'creator_content_screen.dart';

import 'package:get/get.dart';
import 'package:ketua_ui/common/ketua_copy.dart';

import 'provider_services_screen.dart';

import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import 'package:ketua_ui/screen/commerce/commerce_api.dart';
import 'package:ketua_ui/utils/color_res.dart';
import 'package:ketua_ui/utils/font_res.dart';

class EarningsWithdrawalScreen extends StatefulWidget {
  final Future<Map<String, dynamic>> Function()? loader;
  final Future<Map<String, dynamic>> Function(String, Map<String, dynamic>)?
      sender;
  final String? initialCategory;
  final bool showBalance;
  const EarningsWithdrawalScreen({
    super.key,
    this.loader,
    this.sender,
    this.initialCategory,
    this.showBalance = false,
  });
  @override
  State<EarningsWithdrawalScreen> createState() => _EarningsState();
}

enum _EarnPage { services, application, money }

class _EarningsState extends State<EarningsWithdrawalScreen>
    with WidgetsBindingObserver {
  Timer? _approvalRefresh;
  Future<void>? _loading;
  int _requestGeneration = 0;
  final _owner = SessionManager.instance.getUserID();
  Map<String, dynamic>? data;
  String? error;
  bool busy = false;
  final details = TextEditingController();
  final note = TextEditingController();
  final reason = TextEditingController();
  final selectedCategories = <String>{};
  _EarnPage page = _EarnPage.services;
  String t(String key) => KetuaCopy.text(context, key);
  Map get categories =>
      data?['service_categories'] as Map? ??
      const {
        'airstay': 'AirStay',
        'events': 'Events',
        'parties': 'Parties',
        'spa': 'Spa',
        'date_venues': 'Date venues',
        'creator': 'Creator',
        'live_host': 'Live hosting',
        'other': 'Other services',
      };

  void openPage(_EarnPage next) {
    setState(() {
      page = next;
      error = null;
    });
    ModalRoute.of(context)!.addLocalHistoryEntry(
      LocalHistoryEntry(
        onRemove: () {
          if (mounted)
            setState(() {
              page = _EarnPage.services;
              error = null;
            });
        },
      ),
    );
  }

  String currency = 'UGX', method = 'mobile_money';
  String key = purchaseKey();
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    _approvalRefresh = Timer.periodic(const Duration(seconds: 15), (_) {
      if (mounted &&
          !busy &&
          ModalRoute.of(context)?.isCurrent == true &&
          WidgetsBinding.instance.lifecycleState == AppLifecycleState.resumed &&
          (data?['applications'] as List? ?? [])
              .any((a) => a['status'] == 'pending')) {
        unawaited(load());
      }
    });
    if (widget.showBalance) page = _EarnPage.money;
    if (widget.initialCategory != null) {
      selectedCategories
        ..clear()
        ..add(widget.initialCategory!);
    }
    load();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed && mounted && !busy)
      unawaited(load());
  }

  @override
  void dispose() {
    _approvalRefresh?.cancel();
    WidgetsBinding.instance.removeObserver(this);
    details.dispose();
    note.dispose();
    reason.dispose();
    super.dispose();
  }

  Future<void> load({bool force = false}) {
    if (!force && _loading != null) return _loading!;
    final generation = ++_requestGeneration;
    final next = _fetch(generation);
    _loading = next;
    unawaited(next.whenComplete(() {
      if (generation == _requestGeneration) _loading = null;
    }));
    return next;
  }

  Future<void> _fetch(int generation) async {
    try {
      final r = await (widget.loader?.call() ?? commerceRequest('earnings'))
          .timeout(const Duration(seconds: 15));
      if (r['status'] != true)
        throw StateError('${r['message'] ?? 'Unavailable'}');
      if (mounted &&
          generation == _requestGeneration &&
          _owner == SessionManager.instance.getUserID())
        setState(() {
          data = Map<String, dynamic>.from(r['data']);
          final unavailable = (data!['applications'] as List? ?? [])
              .where(
                (a) =>
                    ['pending', 'approved', 'suspended'].contains(a['status']),
              )
              .map((a) => '${a['category']}')
              .toSet();
          selectedCategories.removeWhere(
            (key) => unavailable.contains(key) || !categories.containsKey(key),
          );
          final currencies = (data!['balances'] as List? ?? [])
              .map((b) => '${b['currency_code']}')
              .toList();
          if (currencies.isNotEmpty && !currencies.contains(currency))
            currency = currencies.first;
          error = null;
        });
    } catch (_) {
      if (mounted && generation == _requestGeneration)
        setState(() => error = 'Could not load earnings. Pull to retry.');
    }
  }

  void showError(String message) {
    setState(() => error = message);
    ScaffoldMessenger.of(context)
        .showSnackBar(SnackBar(content: Text(message)));
  }

  Future<void> submit(bool apply) async {
    if (busy) return;
    final balances = List<Map<String, dynamic>>.from(
      (data?['balances'] as List? ?? []).map(
        (e) => Map<String, dynamic>.from(e),
      ),
    );
    final balance =
        balances.where((e) => e['currency_code'] == currency).firstOrNull;
    final amount = (balance?['available_minor'] as num? ?? 0).toInt();
    if (apply &&
        (note.text.trim().length < 10 ||
            reason.text.trim().length < 10 ||
            selectedCategories.isEmpty)) {
      showError(
        t('Choose a service and write at least 10 characters for each answer.'),
      );
      return;
    }
    if (!apply && (details.text.trim().length < 5 || amount <= 0)) {
      showError(
        'Enter payout details and choose a currency with available cash earnings.',
      );
      return;
    }
    if (!apply) {
      final ok = await showDialog<bool>(
        context: context,
        builder: (c) => AlertDialog(
          title: const Text('Request withdrawal'),
          content: Text(
            'Request ${cash(currency, amount, (balance?['decimals'] as num? ?? 0).toInt())} to your ${method == 'bank' ? 'bank' : 'mobile money'} account? This reserves your released earnings. Admin approval and external payment are required.',
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(c, false),
              child: const Text('Cancel'),
            ),
            FilledButton(
              onPressed: () => Navigator.pop(c, true),
              child: const Text('Request'),
            ),
          ],
        ),
      );
      if (ok != true || !mounted) return;
    }
    setState(() => busy = true);
    try {
      final payload = apply
          ? <String, dynamic>{
              'note': note.text.trim(),
              'reason': reason.text.trim(),
              'categories': selectedCategories.toList(),
            }
          : <String, dynamic>{
              'request_key': key,
              'currency_code': currency,
              'expected_amount_minor': amount,
              'method': method,
              'destination': details.text.trim(),
            };
      final path = apply ? 'earnings/apply' : 'earnings/withdraw';
      final r = await (widget.sender?.call(path, payload) ??
          commerceRequest(path, body: payload));
      if (r['status'] != true)
        throw StateError('${r['message'] ?? 'Request failed'}');
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text(
              apply
                  ? t('Application received')
                  : 'Withdrawal requested. No payment sent yet.',
            ),
          ),
        );
        key = purchaseKey();
        details.clear();
        if (apply) {
          selectedCategories.clear();
          note.clear();
          reason.clear();
          if (page == _EarnPage.application) Navigator.pop(context);
        }
        await load(force: true);
      }
    } catch (e) {
      if (mounted) showError(e.toString().replaceFirst('Bad state: ', ''));
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  static const serviceLabels = {
    'airstay': ('Rent out a room', Icons.bed_outlined),
    'events': ('Sell event tickets', Icons.confirmation_number_outlined),
    'parties': ('Host a party', Icons.celebration_outlined),
    'spa': ('Offer a spa service', Icons.spa_outlined),
    'date_venues': ('List a date venue', Icons.place_outlined),
    'creator': ('Share paid content', Icons.video_library_outlined),
    'live_host': ('Host a live show', Icons.mic_none),
    'other': ('Offer another service', Icons.storefront_outlined),
  };

  String serviceName(String key) =>
      t(serviceLabels[key]?.$1 ?? '${categories[key] ?? key}');

  Widget _categoryCard(String category) {
    final application = (data!['applications'] as List? ?? [])
        .where((a) => a['category'] == category)
        .firstOrNull;
    final status = '${application?['status'] ?? 'not_requested'}';
    final available = categories.containsKey(category) &&
        (status == 'not_requested' || status == 'rejected');
    final selected = selectedCategories.contains(category);
    final review = application?['review_note'];
    final statusText = status == 'rejected'
        ? t('You can apply again')
        : status == 'approved'
            ? t('Approved · tap to start')
            : status == 'pending'
                ? t('Waiting for approval')
                : t(label(status));
    final subtitle = [
      if (!available || status == 'rejected') statusText,
      if (status == 'pending' && application?['auto_approve_at'] != null)
        'Next check: ${DateFormat('d MMM, HH:mm').format(DateTime.parse(application!['auto_approve_at']).toLocal())}',
      if (review != null && '$review'.trim().isNotEmpty) '$review',
    ].join('\n');
    final approved = status == 'approved';
    VoidCallback? action;
    if (available) {
      action = () => setState(() {
            if (!selectedCategories.remove(category))
              selectedCategories.add(category);
          });
    } else if (approved && category == 'creator') {
      action = () => Get.to(
            () => CreatorContentScreen(
              currencies: data!['currencies'] as List? ??
                  [
                    for (final b in data!['balances'] as List)
                      {'code': b['currency_code'], 'decimals': b['decimals']},
                  ],
            ),
          );
    } else if (approved &&
        serviceLabels.containsKey(category) &&
        category != 'other') {
      action =
          () => Get.to(() => ProviderServicesScreen(serviceCategory: category));
    }
    action ??= () => _statusDetails(category, application as Map?);
    return Card(
      margin: const EdgeInsets.only(bottom: 8),
      color: selected ? const Color(0xff402532) : ColorRes.surfaceDark,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(16),
        side: BorderSide(
          color: selected ? ColorRes.ketuaAccent : ColorRes.borderDark,
        ),
      ),
      child: Semantics(
        selected: selected,
        child: ListTile(
          minVerticalPadding: 12,
          leading: Icon(
            serviceLabels[category]?.$2 ?? Icons.storefront_outlined,
          ),
          title: Text(
            serviceName(category),
            style: const TextStyle(fontWeight: FontWeight.w600),
          ),
          subtitle: subtitle.isEmpty ? null : Text(subtitle),
          trailing: Icon(
            available
                ? (selected ? Icons.check_box : Icons.check_box_outline_blank)
                : Icons.chevron_right,
            color: selected ? ColorRes.ketuaAccent : ColorRes.textSecondaryDark,
          ),
          onTap: busy ? null : action,
        ),
      ),
    );
  }

  Future<void> _statusDetails(String category, Map? application) async {
    final status = '${application?['status'] ?? 'pending'}';
    final due =
        DateTime.tryParse('${application?['auto_approve_at']}')?.toLocal();
    await showModalBottomSheet<void>(
        context: context,
        showDragHandle: true,
        isScrollControlled: true,
        builder: (c) => SafeArea(
            child: Padding(
                padding: const EdgeInsets.fromLTRB(24, 8, 24, 24),
                child: Column(
                    mainAxisSize: MainAxisSize.min,
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(serviceName(category),
                          style: const TextStyle(
                              fontSize: 22, fontWeight: FontWeight.w700)),
                      const SizedBox(height: 14),
                      Text(
                          status == 'pending'
                              ? 'Waiting for approval'
                              : status == 'approved'
                                  ? 'Service approved'
                                  : 'Service paused',
                          style: const TextStyle(
                              fontSize: 18, fontWeight: FontWeight.w600)),
                      const SizedBox(height: 10),
                      if (status == 'pending') ...[
                        Text(due == null
                            ? 'Your application is with the Ketua team.'
                            : 'Your next approval check is ${DateFormat('d MMM, HH:mm').format(due)}.'),
                        const SizedBox(height: 10),
                        const Text(
                            'We’ll notify you about this service. You can apply for other services while you wait.'),
                      ],
                      if (application?['review_note'] != null)
                        Padding(
                            padding: const EdgeInsets.only(top: 12),
                            child: Text('${application!['review_note']}')),
                      const SizedBox(height: 20),
                      SizedBox(
                          width: double.infinity,
                          child: FilledButton(
                              onPressed: () => Navigator.pop(c),
                              child: const Text('Got it'))),
                    ]))));
  }

  Widget _answerField(TextEditingController controller, String question,
      String hint, int limit) {
    return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      ExcludeSemantics(
          child: Text(t(question),
              style:
                  const TextStyle(fontSize: 18, fontWeight: FontWeight.w600))),
      const SizedBox(height: 6),
      Semantics(
          label: t(question),
          child: TextField(
            controller: controller,
            maxLength: limit,
            minLines: 2,
            maxLines: 4,
            decoration: InputDecoration(helperText: t(hint), helperMaxLines: 3),
          )),
    ]);
  }

  String cash(String code, num amount, int decimals) =>
      '$code ${NumberFormat.currency(symbol: '', decimalDigits: decimals).format(amount / pow10(decimals)).trim()}';
  String label(String value) =>
      {
        'not_requested': 'Ready to apply',
        'pending_payout': 'Pending release',
        'available': 'Released',
        'reserved': 'Withdrawal in progress',
        'pending': 'Application under review',
        'approved': 'Approved earner',
        'suspended': 'Earning access paused',
        'requested': 'Awaiting review',
        'paid': 'Paid',
        'rejected': 'Returned to earnings',
      }[value] ??
      value;
  int pow10(int n) {
    var r = 1;
    for (var i = 0; i < n; i++) {
      r *= 10;
    }
    return r;
  }

  @override
  Widget build(BuildContext context) {
    final choosing = page == _EarnPage.services;
    return Scaffold(
      backgroundColor: ColorRes.bgDark,
      appBar: AppBar(
        title: Text(
          t(switch (page) {
            _EarnPage.services => 'Earn',
            _EarnPage.application => 'Apply to earn',
            _EarnPage.money => 'Earnings',
          }),
        ),
      ),
      bottomNavigationBar: choosing && data != null
          ? SafeArea(
              top: false,
              child: Padding(
                padding: const EdgeInsets.fromLTRB(18, 8, 18, 10),
                child: FilledButton(
                  onPressed: selectedCategories.isEmpty || busy
                      ? null
                      : () => openPage(_EarnPage.application),
                  style: FilledButton.styleFrom(
                    minimumSize: const Size.fromHeight(52),
                  ),
                  child: Text(selectedCategories.length > 1
                      ? '${t('Continue')} (${selectedCategories.length})'
                      : t('Continue')),
                ),
              ),
            )
          : null,
      body: RefreshIndicator(
        onRefresh: load,
        child: ListView(
          key: ValueKey(page),
          physics: const AlwaysScrollableScrollPhysics(),
          keyboardDismissBehavior: ScrollViewKeyboardDismissBehavior.onDrag,
          padding: EdgeInsets.fromLTRB(
            18,
            12,
            18,
            24 + MediaQuery.paddingOf(context).bottom,
          ),
          children: [
            if (error != null)
              Padding(
                padding: const EdgeInsets.only(bottom: 12),
                child: Text(
                  error!,
                  style: const TextStyle(color: Colors.pinkAccent),
                ),
              ),
            if (data == null)
              if (error == null)
                const Center(child: CircularProgressIndicator())
              else
                TextButton(onPressed: load, child: Text(t('Try again'))),
            if (choosing) ...[
              Row(children: [
                Expanded(
                    child: OutlinedButton.icon(
                        onPressed: () =>
                            Get.to(() => const ProviderServicesScreen()),
                        icon: const Icon(Icons.storefront_outlined, size: 20),
                        label: Text(t('Services')))),
                const SizedBox(width: 12),
                Expanded(
                    child: OutlinedButton.icon(
                        onPressed: () => openPage(_EarnPage.money),
                        icon: const Icon(Icons.account_balance_wallet_outlined,
                            size: 20),
                        label: Text(t('Earnings')))),
              ]),
              const SizedBox(height: 24),
            ],
            if (data != null && choosing) ...[
              Text(
                t('Choose a service'),
                style: const TextStyle(fontFamily: FontRes.bold, fontSize: 26),
              ),
              const SizedBox(height: 4),
              Text(
                t('Choose one or more services.'),
                style: const TextStyle(fontSize: 16),
              ),
              const SizedBox(height: 18),
              for (final category in {
                for (final a in data!['applications'] as List? ?? [])
                  if (a['category'] != null) '${a['category']}',
                ...categories.keys.map((key) => '$key'),
              })
                _categoryCard(category),
            ],
            if (data != null && page == _EarnPage.application) ...[
              Text(
                selectedCategories.map(serviceName).join(', '),
                style: const TextStyle(fontFamily: FontRes.bold, fontSize: 24),
              ),
              const SizedBox(height: 8),
              Text(
                t(
                  'Tell us what you will offer. We’ll notify you about each service.',
                ),
              ),
              const SizedBox(height: 20),
              _answerField(note, 'What will you offer?',
                  'Write at least 10 characters.', 500),
              const SizedBox(height: 16),
              _answerField(reason, 'Why choose you?',
                  'Tell us about your skills or experience.', 1500),
              const SizedBox(height: 16),
              FilledButton(
                onPressed: busy ? null : () => submit(true),
                child: Text(t('Send application')),
              ),
            ],
            if (data != null && page == _EarnPage.money) ...[
              for (final b in data!['balances'] as List)
                Card(
                    margin: const EdgeInsets.only(bottom: 16),
                    child: Padding(
                        padding: const EdgeInsets.all(20),
                        child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(t('Available to withdraw'),
                                  style: const TextStyle(fontSize: 15)),
                              const SizedBox(height: 8),
                              Text(
                                  cash(
                                      '${b['currency_code']}',
                                      b['available_minor'] as num,
                                      (b['decimals'] as num).toInt()),
                                  style: const TextStyle(
                                      fontSize: 30,
                                      fontWeight: FontWeight.w700)),
                              const SizedBox(height: 16),
                              const Divider(),
                              const SizedBox(height: 8),
                              Text(
                                  '${t('Pending')} · ${cash('${b['currency_code']}', b['pending_minor'] as num, (b['decimals'] as num).toInt())}'),
                              const SizedBox(height: 4),
                              Text(t('Before fees and review'),
                                  style: const TextStyle(
                                      color: ColorRes.textSecondaryDark)),
                            ]))),
              if ((data!['balances'] as List).isEmpty)
                Padding(
                    padding: const EdgeInsets.symmetric(vertical: 24),
                    child: Text(t('No earnings yet'))),
              if (data!['earner_status'] != 'approved')
                ListTile(
                    contentPadding: EdgeInsets.zero,
                    leading: const Icon(Icons.info_outline),
                    title: Text(t(label('${data!['earner_status']}'))),
                    subtitle:
                        Text(t('Choose a service in Earn to get started.'))),
              if (data!['withdrawals_enabled'] != true)
                const Padding(
                  padding: EdgeInsets.symmetric(vertical: 16),
                  child: Text(
                    'Payouts are being set up. Please check back.',
                  ),
                ),
              if (data!['earner_status'] == 'approved' &&
                  data!['withdrawals_enabled'] == true) ...[
                const SizedBox(height: 20),
                const Text(
                  'Withdraw',
                  style: TextStyle(fontFamily: FontRes.bold, fontSize: 20),
                ),
                DropdownButtonFormField<String>(
                  key: ValueKey('withdraw_$currency'),
                  initialValue: (data!['balances'] as List).any(
                    (b) => b['currency_code'] == currency,
                  )
                      ? currency
                      : null,
                  items: [
                    for (final b in data!['balances'] as List)
                      DropdownMenuItem(
                        value: '${b['currency_code']}',
                        child: Text('${b['currency_code']}'),
                      ),
                  ],
                  onChanged: busy ? null : (v) => setState(() => currency = v!),
                ),
                DropdownButtonFormField<String>(
                  initialValue: method,
                  items: const [
                    DropdownMenuItem(
                      value: 'mobile_money',
                      child: Text('Mobile money'),
                    ),
                    DropdownMenuItem(
                      value: 'bank',
                      child: Text('Bank account'),
                    ),
                  ],
                  onChanged: busy ? null : (v) => setState(() => method = v!),
                ),
                TextField(
                  controller: details,
                  maxLength: 500,
                  maxLines: 3,
                  decoration: const InputDecoration(
                    labelText: 'Account name, number and provider',
                    helperText:
                        'Shared privately with the administrator for payout.',
                  ),
                ),
                FilledButton(
                  onPressed: busy ? null : () => submit(false),
                  child: Text(busy ? 'Submitting…' : 'Review withdrawal'),
                ),
              ],
              const SizedBox(height: 24),
              const Text(
                'Withdrawal history',
                style: TextStyle(fontFamily: FontRes.bold, fontSize: 20),
              ),
              if ((data!['withdrawals'] as List).isEmpty)
                const Padding(
                  padding: EdgeInsets.symmetric(vertical: 16),
                  child: Text('No withdrawals yet'),
                ),
              for (final w in data!['withdrawals'] as List)
                Card(
                  margin: const EdgeInsets.only(bottom: 12),
                  child: ListTile(
                    title: Text(
                      '${cash('${w['currency_code']}', w['amount_minor'] as num, (data!['balances'] as List).where((b) => b['currency_code'] == w['currency_code']).firstOrNull?['decimals'] ?? (w['currency_code'] == 'USD' ? 2 : 0))} · ${label('${w['status']}')}',
                    ),
                    subtitle: Text(
                      '${w['review_note'] ?? 'Awaiting review'}${w['payment_reference'] == null ? '' : '\nReference: ${w['payment_reference']}'}',
                    ),
                  ),
                ),
              const SizedBox(height: 16),
              if (data!.containsKey('stars_received'))
                ExpansionTile(
                    tilePadding: EdgeInsets.zero,
                    leading: const Icon(Icons.star_outline),
                    title: Text('${data!['stars_received']} Stars received'),
                    children: [
                      const Padding(
                          padding: EdgeInsets.only(bottom: 12),
                          child: Text(
                              'Paid Stars can earn money after review. Free Stars do not create cash earnings.')),
                      for (final receipt in data!['star_receipts'] as List)
                        ListTile(
                          leading: const Icon(Icons.star_outline),
                          title: Text('Star #${receipt['id']}'),
                          subtitle: Text(
                            (receipt['gross_minor'] as num? ?? 0) <= 0
                                ? 'Profile signal · no cash credit'
                                : '${cash('${receipt['currency_code']}', receipt['gross_minor'] as num, (data!['balances'] as List).where((b) => b['currency_code'] == receipt['currency_code']).firstOrNull?['decimals'] ?? (receipt['currency_code'] == 'USD' ? 2 : 0))} funded before creator share · ${label('${receipt['status']}')}',
                          ),
                        ),
                    ]),
              ExpansionTile(
                  tilePadding: EdgeInsets.zero,
                  title: Text(t('How payouts work')),
                  children: [
                    Padding(
                        padding: const EdgeInsets.only(bottom: 16),
                        child: Text(
                            '${data!['message'] ?? 'Earnings are reviewed after the service is complete.'}')),
                  ]),
            ],
          ],
        ),
      ),
    );
  }
}
