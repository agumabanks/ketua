import 'dart:async';
import 'package:ketua_ui/service/pending_operation_store.dart';
import 'package:ketua_ui/service/session_manager.dart';
import 'wallet_topup.dart';
import 'package:ketua_ui/common/button/app_back_button.dart';
import 'ugx_amount_formatter.dart';
import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import 'package:get/get.dart';
import 'package:webview_flutter_plus/webview_flutter_plus.dart';
import 'package:ketua_ui/utils/color_res.dart';
import 'commerce_api.dart';
import 'super_likes_screen.dart';

class AccountWalletScreen extends StatefulWidget {
  final Future<Map<String, dynamic>> Function()? walletLoader;
  final Future<Map<String, dynamic>> Function(
      String path, Map<String, dynamic> body)? paymentRequest;
  final bool initialTopup;
  const AccountWalletScreen(
      {super.key,
      this.walletLoader,
      this.paymentRequest,
      this.initialTopup = false});
  @override
  State<AccountWalletScreen> createState() => _WalletState();
}

class _WalletState extends State<AccountWalletScreen>
    with WidgetsBindingObserver {
  Map<String, dynamic>? data;
  final amount = TextEditingController(text: '10,000');
  bool busy = false;
  bool addingMoney = false;
  String? pendingOrder, pendingKey;
  final Map<int, String> packKeys = {};
  int? pendingAmount;
  bool restoredPending = false;
  String? error;
  @override
  void initState() {
    super.initState();
    addingMoney = widget.initialTopup;
    WidgetsBinding.instance.addObserver(this);
    load();
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    _timer?.cancel();
    payerPhone.dispose();
    payerName.dispose();
    amount.dispose();
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed && !busy) {
      if (pendingKey != null) {
        check();
      } else {
        load();
      }
    }
  }

  void openTopup() {
    setState(() {
      addingMoney = true;
      error = null;
    });
    ModalRoute.of(context)!
        .addLocalHistoryEntry(LocalHistoryEntry(onRemove: () {
      if (mounted)
        setState(() {
          addingMoney = false;
          error = null;
        });
    }));
  }

  final int _owner = SessionManager.instance.getUserID();
  final payerPhone = TextEditingController();
  final payerName =
      TextEditingController(text: SessionManager.instance.getUser()?.fullname);
  final Map<String, PendingOperation> _journal = {};
  final Map<String, DateTime> _retryAt = {};
  Timer? _timer;
  int _loadVersion = 0;
  bool get _active => mounted && SessionManager.instance.getUserID() == _owner;
  String get route => data?['payment_provider'] ?? 'pesapal';
  int _serviceFee(int base) { final bps = (data?['service_fee_bps'] as num?)?.toInt() ?? 0; return ((base * bps + 5000) ~/ 10000); }
  String _serviceRateLabel() { final bps = (data?['service_fee_bps'] as num?)?.toInt() ?? 0; return '${(bps / 100).toStringAsFixed(2)}%'; }
  bool get _newObPay => pendingKey == null && route == 'obpay';
  String? _currentProvider;
  String? _phoneLast4;
  String? _nextAction;
  bool get _waitOnly =>
      pendingKey != null &&
      (_currentProvider == 'obpay' ||
          _currentProvider == 'review' ||
          pendingOrder == null ||
          _nextAction == 'check_status');
  List<Map<String, dynamic>> _orders = [];

  Future<Map<String, dynamic>> _post(String path, Map<String, dynamic> body) =>
      widget.paymentRequest?.call(path, body) ??
      commerceRequest(path, body: body);

  void _scheduleCheck(dynamic retryAfter) {
    final key = pendingKey;
    if (key == null) return;
    final seconds = int.tryParse('$retryAfter') ?? 0;
    if (seconds > 0) {
      final deadline = DateTime.now().add(Duration(seconds: seconds));
      if (_retryAt[key]?.isAfter(deadline) != true) _retryAt[key] = deadline;
    }
    _timer?.cancel();
    final remaining = _retryAt[key]?.difference(DateTime.now());
    if (remaining == null || remaining <= Duration.zero) {
      _retryAt.remove(key);
      return;
    }
    _timer = Timer(remaining, () {
      if (_active) setState(() => _retryAt.remove(key));
    });
  }

  void _select(Map<String, dynamic> order) {
    pendingOrder = order['id'];
    pendingKey = order['idempotency_key'];
    pendingAmount = order['amount_minor'];
    amount.text = UgxAmountFormatter.format(pendingAmount!);
    _currentProvider = order.containsKey('payment_provider')
        ? (order['payment_provider'] ?? 'review')
        : 'pesapal';
    _phoneLast4 = order['phone_last4']?.toString();
    _nextAction = order['next_action'];
    _scheduleCheck(order['retry_after']);
    error = null;
  }

  void _clearPending() {
    _timer?.cancel();
    pendingKey =
        pendingOrder = _currentProvider = _phoneLast4 = _nextAction = null;
    pendingAmount = null;
    payerPhone.clear();
    error = null;
  }

  Future<void> _retire(String key) async {
    final operation = _journal[key];
    if (operation != null) {
      await PendingOperationStore.instance.complete(operation);
      _journal.remove(key);
    }
  }

  Future<void> load() async {
    if (!_active) return;
    final generation = ++_loadVersion;
    try {
      final result = await (widget.walletLoader?.call() ??
          commerceRequest('account/wallet?payment_version=2'));
      if (result['status'] != true) throw StateError('Unavailable');
      if (!_active || generation != _loadVersion) return;
      final local =
          await PendingOperationStore.instance.pending(WalletTopup.scope);
      if (!_active || generation != _loadVersion) return;
      final orders =
          List<Map<String, dynamic>>.from(result['pending_orders'] ?? []);
      final keys = orders.map((o) => o['idempotency_key']).toSet();
      for (final operation in local) {
        _journal[operation.key] = operation;
        if (!keys.contains(operation.key)) {
          orders.insert(0, WalletTopup.unresolved(operation));
        }
      }
      setState(() {
        data = result;
        error = null;
        _orders = orders;
        final selected =
            orders.firstWhereOrNull((o) => o['idempotency_key'] == pendingKey);
        if (selected != null &&
            (pendingOrder == null || selected['id'] != null)) {
          _select(selected);
        } else if (!restoredPending &&
            pendingKey == null &&
            orders.isNotEmpty) {
          _select(orders.first);
        }
        restoredPending = true;
      });
    } catch (_) {
      if (_active && generation == _loadVersion)
        setState(() => error = 'Could not load your balance.');
    }
  }

  Future<void> check() async {
    final key = pendingKey;
    if (!_active || key == null || busy || _retryAt.containsKey(key)) return;
    setState(() {
      busy = true;
      error = null;
      if (_currentProvider == 'obpay') _scheduleCheck(30);
    });
    try {
      final r = await _post('payments/status', {
        if (pendingOrder != null)
          'order_id': pendingOrder
        else
          'idempotency_key': key,
      });
      if (!_active || key != pendingKey) return;
      final details = r['data'];
      if (r['status'] != true ||
          details is! Map ||
          (pendingOrder != null && details['id'] != pendingOrder) ||
          (details['idempotency_key'] != null &&
              details['idempotency_key'] != key)) {
        _scheduleCheck(r['retry_after']);
        throw StateError('Unconfirmed payment');
      }
      pendingOrder = details['id'];
      _scheduleCheck(details['retry_after']);
      final state = details['status'];
      if (['settled', 'failed', 'reversed'].contains(state)) {
        await _retire(key);
        if (!_active) return;
        _clearPending();
        _orders.removeWhere((o) => o['idempotency_key'] == key);
      }
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(
          content: Text(state == 'settled'
              ? 'Payment confirmed. Wallet updated.'
              : 'Payment: ${state ?? 'pending'}')));
      await load();
    } catch (_) {
      if (_active)
        setState(() => error =
            'Payment unconfirmed. Keep this reference and check again before paying.');
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  Future<void> topup() async {
    if (!_active || busy || _waitOnly) return;
    final value = UgxAmountFormatter.parse(amount.text);
    if (value == null || value < 1000 || value > 1000000) {
      setState(() => error = 'Enter UGX 1,000–1,000,000');
      return;
    }
    if (pendingAmount != null && pendingAmount != value) {
      setState(() =>
          error = 'Check the previous payment before changing its amount.');
      return;
    }
    final provider = _currentProvider ?? route;
    if (!['pesapal', 'obpay'].contains(provider)) return;
    final obpay = provider == 'obpay';
    final phone = obpay ? WalletTopup.ugandaPhone(payerPhone.text) : null;
    final name = payerName.text.trim();
    if (obpay && (phone == null || name.isEmpty)) {
      setState(
          () => error = 'Enter your name and a valid Uganda mobile number.');
      return;
    }
    _loadVersion++;
    setState(() {
      busy = true;
      error = null;
    });
    var verify = false;
    try {
      if (obpay) {
        final approved = await showDialog<bool>(
          context: context,
          builder: (context) => AlertDialog(
            title: const Text('Confirm mobile money'),
            content: Text(
                'Request UGX ${UgxAmountFormatter.format(value + _serviceFee(value))} on +$phone for $name? This includes a ${_serviceRateLabel()} Service Fee. Only enter your PIN in the network prompt.'),
            actions: [
              TextButton(
                  onPressed: () => Navigator.pop(context, false),
                  child: const Text('Cancel')),
              FilledButton(
                  onPressed: () => Navigator.pop(context, true),
                  child: const Text('Request payment')),
            ],
          ),
        );
        if (approved != true || !_active) return;
      }
      if (pendingKey == null) {
        final op = await WalletTopup.prepare(value, provider, phone);
        if (!_active) return;
        _journal[op.key] = op;
        _select(WalletTopup.unresolved(op));
        _orders.insert(0, WalletTopup.unresolved(op));
      }
      final key = pendingKey!;
      final r = await _post('payments/topup', {
        'kind': 'topup',
        'currency_code': 'UGX',
        'amount_minor': value,
        'idempotency_key': key,
        'payment_version': 2,
        'payment_provider': provider,
        if (obpay) 'phone_number': phone,
        if (obpay) 'customer_name': name,
      });
      if (!_active) return;
      if (r['status'] != true || r['order_id'] == null) {
        if (r['not_submitted'] == true) {
          await _retire(key);
          if (!_active) return;
          _clearPending();
          _orders.removeWhere((o) => o['idempotency_key'] == key);
          await load();
          error = 'Payment unavailable. Review the current payment method.';
          return;
        }
        _scheduleCheck(r['retry_after']);
        throw StateError('Submission uncertain');
      }
      pendingOrder = r['order_id'];
      final action = r['next_action'];
      _nextAction = action;
      if (r['settled'] == true || action == 'settled') {
        verify = true;
      } else if (obpay || r['payment_provider'] == 'obpay') {
        _currentProvider = 'obpay';
        payerPhone.clear();
        _nextAction = action == 'await_prompt' ? action : 'check_status';
        _scheduleCheck(30);
        _scheduleCheck(r['retry_after']);
      } else {
        final url = WalletTopup.pesapalUrl(r['checkout_url']);
        if (url == null || (action != null && action != 'redirect')) {
          _nextAction = 'check_status';
          throw StateError('No verified checkout');
        }
        await Get.to(() => _Checkout(url: url));
        verify = true;
      }
      final current =
          _orders.firstWhereOrNull((o) => o['idempotency_key'] == key);
      current?.addAll({
        'id': pendingOrder,
        'payment_provider': _currentProvider,
        'next_action': _nextAction
      });
    } catch (_) {
      if (_active) {
        if (obpay && pendingKey != null) _scheduleCheck(30);
        error = pendingKey == null
            ? 'Could not save your payment request. Please try again.'
            : 'Payment unconfirmed. Check its status before paying again.';
      }
    } finally {
      if (mounted) setState(() => busy = false);
    }
    if (_active && verify) await check();
  }

  Future<void> startAnotherTopup() async {
    final confirmed = await showDialog<bool>(
        context: context,
        builder: (context) => AlertDialog(
              title: const Text('Start another top-up?'),
              content: const Text(
                  'Your earlier payment can still complete and credit your account. Check it first if you already approved payment on your phone.'),
              actions: [
                TextButton(
                    onPressed: () => Navigator.pop(context, false),
                    child: const Text('Go back')),
                FilledButton(
                    onPressed: () => Navigator.pop(context, true),
                    child: const Text('Start another')),
              ],
            ));
    if (confirmed != true || !mounted) return;
    setState(_clearPending);
  }

  String money(dynamic code, dynamic minor) {
    final decimals = code == 'USD' ? 2 : 0;
    return '$code ${NumberFormat.currency(symbol: '', decimalDigits: decimals).format((minor as num) / (decimals == 2 ? 100 : 1)).trim()}';
  }

  Future<void> buyPack(Map p) async {
    if (busy) return;
    setState(() => busy = true);
    try {
      final ok = await confirmAccountPurchase(context,
          title: '${p['quantity']} gift coins',
          kind: 'pack',
          itemId: '${p['id']}',
          currency: p['currency_code'],
          amount: p['amount_minor'],
          idempotencyKey: packKeys.putIfAbsent(p['id'], purchaseKey));
      if (ok) packKeys.remove(p['id']);
      await load();
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  Widget section(String text) => Padding(
      padding: const EdgeInsets.only(top: 24, bottom: 12),
      child: Text(text,
          style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700)));

  @override
  Widget build(BuildContext context) => Scaffold(
        backgroundColor: ColorRes.bgDark,
        appBar: AppBar(
            leading: const AppBackButton(),
            title: Text(addingMoney ? 'Add money' : 'Wallet')),
        body: RefreshIndicator(
            onRefresh: () async {
              if (!busy) await load();
            },
            child: ListView(
              key: ValueKey(addingMoney),
              physics: const AlwaysScrollableScrollPhysics(),
              keyboardDismissBehavior: ScrollViewKeyboardDismissBehavior.onDrag,
              padding: EdgeInsets.fromLTRB(
                  20, 12, 20, 24 + MediaQuery.paddingOf(context).bottom),
              children: [
                if (!addingMoney && error != null)
                  TextButton(
                      onPressed: busy ? null : load,
                      child: const Text('Retry wallet')),
                Container(
                    padding: const EdgeInsets.all(22),
                    decoration: BoxDecoration(
                        borderRadius: BorderRadius.circular(20),
                        color: ColorRes.surfaceDark,
                        border: Border.all(color: Colors.white12)),
                    child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          const Row(children: [
                            Icon(Icons.account_balance_wallet_outlined,
                                size: 18, color: Colors.white70),
                            SizedBox(width: 8),
                            Expanded(
                                child: Text('Available balance',
                                    style: TextStyle(
                                        color: Colors.white70, fontSize: 13)))
                          ]),
                          const SizedBox(height: 12),
                          if (data == null)
                            const Text('Loading…')
                          else if ((data!['wallets'] as List? ?? []).isEmpty)
                            const Text('UGX 0',
                                style: TextStyle(
                                    fontSize: 32, fontWeight: FontWeight.w800))
                          else
                            for (final w in data!['wallets']) ...[
                              Text(
                                  money(w['currency_code'], w['balance_minor']),
                                  style: const TextStyle(
                                      fontSize: 32,
                                      fontWeight: FontWeight.w800)),
                              if (w['frozen'] == true || w['frozen'] == 1)
                                const Text('Account under review',
                                    style: TextStyle(color: Colors.amber)),
                            ],
                        ])),
                if (!addingMoney) ...[
                  const SizedBox(height: 16),
                  FilledButton.icon(
                      onPressed: openTopup,
                      icon: const Icon(Icons.add),
                      label: const Text('Add money')),
                  for (final order in _orders)
                    ListTile(
                        leading: const Icon(Icons.schedule),
                        title: const Text('Payment pending'),
                        subtitle: Text(
                            'UGX ${UgxAmountFormatter.format(order['amount_minor'])} · ${order['payment_provider'] == 'obpay' ? 'ObPay' : order.containsKey('payment_provider') && order['payment_provider'] == null ? 'Under review' : 'Pesapal'}\n${order['created_at'] ?? 'Awaiting confirmation'}'),
                        trailing: const Icon(Icons.chevron_right),
                        onTap: busy
                            ? null
                            : () {
                                _select(order);
                                openTopup();
                              }),
                ],
                if (addingMoney) ...[
                  section('Amount to add'),
                  const Text('Pay with Mobile Money. Top-ups are in UGX.',
                      style: TextStyle(color: ColorRes.textSecondaryDark)),
                  const SizedBox(height: 12),
                  TextField(
                      key: const ValueKey('wallet-amount'),
                      controller: amount,
                      readOnly: busy || pendingAmount != null,
                      onChanged: (_) => setState(() {}),
                      keyboardType: TextInputType.number,
                      inputFormatters: [UgxAmountFormatter()],
                      style: const TextStyle(
                          fontSize: 26, fontWeight: FontWeight.w600),
                      decoration: const InputDecoration(
                          labelText: 'Amount',
                          prefixText: 'UGX  ',
                          helperText: 'Min 1,000 · Max 1,000,000')),
                  if (route == 'obpay' && pendingAmount == null) ...[
                    const SizedBox(height: 8),
                    Builder(builder: (_) {
                      final base = int.tryParse(amount.text.replaceAll(',', '')) ?? 0;
                      final fee = _serviceFee(base);
                      return Text('Service Fee (${_serviceRateLabel()}): UGX ${UgxAmountFormatter.format(fee)}\nTotal charged: UGX ${UgxAmountFormatter.format(base + fee)}',
                          style: const TextStyle(color: ColorRes.textSecondaryDark));
                    }),
                  ],
                  const SizedBox(height: 12),
                  if (pendingAmount == null)
                    Wrap(spacing: 8, runSpacing: 4, children: [
                      for (final n in [10000, 20000, 50000])
                        ActionChip(
                            label: Text(UgxAmountFormatter.format(n)),
                            onPressed: busy
                                ? null
                                : () => setState(() =>
                                    amount.text = UgxAmountFormatter.format(n)))
                    ]),
                  if (_newObPay) ...[
                    TextField(
                      key: const ValueKey('payer-name'),
                      controller: payerName,
                      readOnly: busy,
                      textCapitalization: TextCapitalization.words,
                      maxLength: 80,
                      decoration:
                          const InputDecoration(labelText: 'Payer name'),
                    ),
                    TextField(
                      key: const ValueKey('payer-phone'),
                      controller: payerPhone,
                      readOnly: busy,
                      keyboardType: TextInputType.phone,
                      decoration: const InputDecoration(
                          labelText: 'Mobile money number',
                          hintText: '07XX XXX XXX'),
                    ),
                    const SizedBox(height: 8),
                    const Text('ObPay · MTN or Airtel Uganda'),
                  ],
                  const SizedBox(height: 16),
                  if (pendingKey != null) ...[
                    Text(_currentProvider == 'obpay'
                        ? (_nextAction == 'await_prompt'
                            ? 'ObPay · Approve the network prompt on your phone${_phoneLast4 == null ? '' : ' ending in $_phoneLast4'}. Never share your PIN.'
                            : 'ObPay · Waiting for confirmation. Please check before paying again.')
                        : _currentProvider == 'review'
                            ? 'Payment under review. Keep your reference and contact support.'
                            : 'Pesapal · Payment pending'),
                    const SizedBox(height: 8),
                    SelectableText('Reference: ${pendingOrder ?? pendingKey}'),
                  ],
                  if (!_waitOnly)
                    FilledButton(
                        onPressed: !busy &&
                                (pendingOrder != null ||
                                    data?['payments_available'] == true)
                            ? topup
                            : null,
                        child: Padding(
                            padding: const EdgeInsets.symmetric(vertical: 6),
                            child: Text(busy
                                ? 'Please wait…'
                                : pendingOrder != null
                                    ? 'Resume payment'
                                    : 'Continue with Mobile Money'))),
                  if (data != null &&
                      pendingKey == null &&
                      data?['payments_available'] != true)
                    const Padding(
                        padding: EdgeInsets.only(top: 10),
                        child: Text('Top-ups are temporarily unavailable.')),
                  if (pendingKey != null)
                    TextButton(
                        onPressed: busy || _retryAt.containsKey(pendingKey)
                            ? null
                            : check,
                        child: Text(_retryAt.containsKey(pendingKey)
                            ? 'Check again shortly'
                            : 'Check payment')),
                  if (pendingAmount != null && !_waitOnly)
                    TextButton(
                        onPressed: busy ? null : startAnotherTopup,
                        child: const Text('Start another top-up')),
                  if (error != null)
                    Padding(
                        padding: const EdgeInsets.symmetric(vertical: 12),
                        child: Text(error!,
                            style: const TextStyle(color: Colors.pinkAccent))),
                ],
                if (!addingMoney) ...[
                  const SizedBox(height: 20),
                  ExpansionTile(
                      tilePadding: EdgeInsets.zero,
                      title: const Text('Gift coins'),
                      subtitle: Text(
                          '${NumberFormat.decimalPattern('en_US').format(data?['gift_coins'] ?? 0)} gift coins'),
                      children: [
                        const Text('For gifts in chats and live shows.'),
                        if ((data?['coin_packs'] as List? ?? [])
                            .isNotEmpty) ...[
                          const SizedBox(height: 10),
                          for (final p in data!['coin_packs'])
                            Container(
                                margin: const EdgeInsets.only(bottom: 8),
                                decoration: BoxDecoration(
                                    color: ColorRes.surfaceDark,
                                    borderRadius: BorderRadius.circular(16),
                                    border:
                                        Border.all(color: ColorRes.borderDark)),
                                child: ListTile(
                                    contentPadding: const EdgeInsets.symmetric(
                                        horizontal: 16, vertical: 6),
                                    leading: const Icon(Icons.auto_awesome,
                                        color: Color(0xFFE7BC43)),
                                    title: Text(
                                        '${NumberFormat.decimalPattern('en_US').format(p['quantity'])} coins',
                                        style: const TextStyle(
                                            fontWeight: FontWeight.w600)),
                                    subtitle: p['qa_only'] == true || p['qa_only'] == 1
                                        ? const Text('Test pack')
                                        : null,
                                    trailing: Text(
                                        money(p['currency_code'],
                                            p['amount_minor']),
                                        style: const TextStyle(
                                            fontWeight: FontWeight.w700)),
                                    onTap: busy ? null : () => buyPack(p))),
                        ],
                      ]),
                  ListTile(
                      contentPadding: EdgeInsets.zero,
                      leading: const Icon(Icons.star_outline),
                      title: const Text('Super Likes'),
                      subtitle: const Text('Get Stars to show extra interest'),
                      trailing: const Icon(Icons.chevron_right),
                      onTap: () => Get.to(() => const SuperLikesScreen())),
                  section('Recent activity'),
                  if ((data?['transactions'] as List? ?? []).isEmpty)
                    const Text('Your transactions will appear here.',
                        style: TextStyle(
                            color: ColorRes.textSecondaryDark, fontSize: 13)),
                  for (final t in data?['transactions'] ?? [])
                    ListTile(
                        contentPadding: EdgeInsets.zero,
                        leading: Icon(
                            (t['amount_minor'] as num) >= 0
                                ? Icons.south_west
                                : Icons.north_east,
                            color: (t['amount_minor'] as num) >= 0
                                ? const Color(0xFF80D9B4)
                                : ColorRes.textSecondaryDark),
                        title: Text({
                              'qa_credit': 'Test credit',
                              'topup': 'Money added',
                              'pack': 'Coin or Star pack',
                              'ticket': 'Live / event ticket',
                              'refund': 'Refund',
                              'plan': 'Membership'
                            }[t['kind']] ??
                            'Account activity'),
                        subtitle: Text('${t['created_at']}',
                            style: const TextStyle(fontSize: 12)),
                        trailing: Text(
                            money(t['currency_code'], t['amount_minor']),
                            style:
                                const TextStyle(fontWeight: FontWeight.w600))),
                ],
              ],
            )),
      );
}

class _Checkout extends StatefulWidget {
  final Uri url;
  const _Checkout({required this.url});
  @override
  State<_Checkout> createState() => _CheckoutState();
}

class _CheckoutState extends State<_Checkout> {
  late final WebViewControllerPlus controller;
  bool loading = true;
  bool failed = false;
  @override
  void initState() {
    super.initState();
    controller = WebViewControllerPlus()
      ..setJavaScriptMode(JavaScriptMode.unrestricted)
      ..setNavigationDelegate(NavigationDelegate(onWebResourceError: (error) {
        if (error.isForMainFrame == true && mounted)
          setState(() {
            failed = true;
            loading = false;
          });
      }, onPageFinished: (_) {
        if (mounted) setState(() => loading = false);
      }, onNavigationRequest: (r) {
        final u = Uri.tryParse(r.url);
        if (u?.scheme == 'https' &&
            u?.userInfo == '' &&
            u?.port == 443 &&
            u?.host == 'ketua.sanaa.co' &&
            u?.path == '/api/payments/pesapal/return') {
          Navigator.pop(context);
          return NavigationDecision.prevent;
        }
        if (u == null ||
            u.scheme != 'https' ||
            u.userInfo.isNotEmpty ||
            u.port != 443 ||
            !(u.host == 'pesapal.com' || u.host.endsWith('.pesapal.com')))
          return NavigationDecision.prevent;
        return NavigationDecision.navigate;
      }))
      ..loadRequest(widget.url);
  }

  @override
  Widget build(BuildContext context) => Scaffold(
      appBar: AppBar(
          leading: const AppBackButton(),
          title: const Text('Secure mobile money')),
      body: Stack(children: [
        WebViewWidget(controller: controller),
        if (failed)
          Center(
              child: FilledButton(
                  onPressed: () {
                    setState(() {
                      failed = false;
                      loading = true;
                    });
                    controller.reload();
                  },
                  child: const Text('Connection interrupted. Retry checkout'))),
        if (loading) const LinearProgressIndicator()
      ]));
}
