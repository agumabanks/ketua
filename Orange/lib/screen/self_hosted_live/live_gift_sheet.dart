import 'package:flutter/material.dart';
import 'package:ketua_ui/model/setting_model.dart';
import 'package:ketua_ui/screen/commerce/ugx_amount_formatter.dart';

String giftSymbol(String name) {
  final n = name.toLowerCase();
  if (n.contains('rose')) return '🌹';
  if (n.contains('spark')) return '✨';
  if (n.contains('heart')) return '💖';
  if (n.contains('crown')) return '👑';
  if (n.contains('galaxy')) return '🌌';
  if (n.contains('tip')) return '🪙';
  if (n.contains('vibe')) return '🔥';
  return '🎁';
}

class LiveGiftSelection {
  final Gifts gift;
  final int quantity;
  final String note;
  const LiveGiftSelection(this.gift, this.quantity, this.note);
  int get total => (gift.coinPrice ?? 0) * quantity;
}

class LiveGiftSheet extends StatefulWidget {
  final List<Gifts> gifts;
  final int wallet;
  final bool request;
  final int? initialGiftId;
  final VoidCallback addCoins;
  const LiveGiftSheet(
      {super.key,
      required this.gifts,
      required this.wallet,
      required this.addCoins,
      this.request = false,
      this.initialGiftId});
  @override
  State<LiveGiftSheet> createState() => _GiftSheetState();
}

class _GiftSheetState extends State<LiveGiftSheet> {
  Gifts? selected;
  int quantity = 1;
  bool withRequest = false;
  final note = TextEditingController(),
      coins = TextEditingController(text: '25');
  String? error;
  @override
  void initState() {
    super.initState();
    withRequest = widget.request;
    if (widget.gifts.isNotEmpty)
      selected =
          widget.gifts.where((g) => g.id == widget.initialGiftId).firstOrNull ??
              widget.gifts.first;
  }

  @override
  void dispose() {
    note.dispose();
    coins.dispose();
    super.dispose();
  }

  int get count => selected?.isTip == true
      ? (UgxAmountFormatter.parse(coins.text) ?? 0)
      : quantity;
  int get total => (selected?.coinPrice ?? 0) * count;
  @override
  Widget build(BuildContext context) => SafeArea(
          child: Padding(
        padding:
            EdgeInsets.only(bottom: MediaQuery.viewInsetsOf(context).bottom),
        child: ConstrainedBox(
            constraints: BoxConstraints(
                maxHeight: MediaQuery.sizeOf(context).height * .9),
            child: ListView(
                shrinkWrap: true,
                padding: const EdgeInsets.fromLTRB(20, 8, 20, 24),
                children: [
                  Row(children: [
                    Expanded(
                        child: Text(
                            withRequest
                                ? 'Make a request'
                                : 'Make their moment',
                            style: const TextStyle(
                                fontSize: 24, fontWeight: FontWeight.w800))),
                    IconButton(
                        tooltip: 'Close gifts',
                        onPressed: () => Navigator.pop(context),
                        icon: const Icon(Icons.close))
                  ]),
                  Row(children: [
                    const Icon(Icons.toll_rounded,
                        color: Color(0xFFF6D58C), size: 18),
                    const SizedBox(width: 6),
                    Expanded(
                        child: Text(
                            '${UgxAmountFormatter.format(widget.wallet)} coins',
                            style: const TextStyle(color: Color(0xFFF6D58C)))),
                    TextButton(
                        onPressed: widget.addCoins,
                        child: const Text('Add coins'))
                  ]),
                  if (widget.gifts.isEmpty)
                    const Padding(
                        padding: EdgeInsets.all(20),
                        child: Text('Gifts are loading. Close and try again.')),
                  GridView.builder(
                      shrinkWrap: true,
                      physics: const NeverScrollableScrollPhysics(),
                      itemCount: widget.gifts.length,
                      gridDelegate:
                          const SliverGridDelegateWithMaxCrossAxisExtent(
                              maxCrossAxisExtent: 150,
                              mainAxisExtent: 126,
                              crossAxisSpacing: 8,
                              mainAxisSpacing: 8),
                      itemBuilder: (c, i) {
                        final g = widget.gifts[i];
                        final active = selected?.id == g.id;
                        return Semantics(
                            selected: active,
                            child: Material(
                                color: active
                                    ? const Color(0xFF4D2E47)
                                    : const Color(0xFF24212D),
                                borderRadius: BorderRadius.circular(20),
                                child: InkWell(
                                    borderRadius: BorderRadius.circular(20),
                                    onTap: () => setState(() {
                                          selected = g;
                                          error = null;
                                        }),
                                    child: AnimatedContainer(
                                        duration: MediaQuery
                                                .disableAnimationsOf(context)
                                            ? Duration.zero
                                            : const Duration(milliseconds: 180),
                                        padding: const EdgeInsets.all(10),
                                        decoration: BoxDecoration(
                                            borderRadius:
                                                BorderRadius.circular(20),
                                            border: Border.all(
                                                color: active
                                                    ? const Color(0xFFFFA9C9)
                                                    : Colors.transparent,
                                                width: 1.5)),
                                        child: Column(
                                            mainAxisAlignment:
                                                MainAxisAlignment.center,
                                            children: [
                                              Text(giftSymbol(g.name ?? ''),
                                                  style: const TextStyle(
                                                      fontSize: 32)),
                                              const SizedBox(height: 6),
                                              Text(g.name ?? 'Gift',
                                                  maxLines: 1,
                                                  overflow:
                                                      TextOverflow.ellipsis),
                                              Text(
                                                  g.isTip
                                                      ? 'Choose coins'
                                                      : '${g.coinPrice} coins',
                                                  style: const TextStyle(
                                                      fontSize: 11,
                                                      color: Color(0xFFF6D58C)))
                                            ])))));
                      }),
                  const SizedBox(height: 16),
                  if (selected?.isTip == true)
                    TextField(
                        controller: coins,
                        keyboardType: TextInputType.number,
                        inputFormatters: [UgxAmountFormatter()],
                        onChanged: (_) => setState(() {}),
                        decoration: const InputDecoration(
                            labelText: 'Coins to gift',
                            helperText: '1–10,000 coins',
                            border: OutlineInputBorder()))
                  else
                    Wrap(spacing: 8, children: [
                      for (final n in [1, 5, 10])
                        ChoiceChip(
                            label: Text('× $n'),
                            selected: quantity == n,
                            onSelected: (_) => setState(() => quantity = n))
                    ]),
                  SwitchListTile(
                      contentPadding: EdgeInsets.zero,
                      title: const Text('Attach a request'),
                      value: withRequest,
                      onChanged: (v) => setState(() => withRequest = v)),
                  if (withRequest)
                    TextField(
                        controller: note,
                        maxLength: 240,
                        maxLines: 2,
                        textCapitalization: TextCapitalization.sentences,
                        decoration: const InputDecoration(
                            hintText: 'A song, a shout-out, a question…',
                            labelText: 'Only you and the host can see this',
                            border: OutlineInputBorder())),
                  Text(
                      withRequest
                          ? 'Charged now as a gift. Requests are optional for the host.'
                          : 'This gift goes to the host immediately.',
                      style:
                          const TextStyle(fontSize: 12, color: Colors.white60)),
                  if (error != null)
                    Padding(
                        padding: const EdgeInsets.only(top: 8),
                        child: Text(error!,
                            style: const TextStyle(color: Colors.pinkAccent))),
                  const SizedBox(height: 16),
                  FilledButton.icon(
                      style: FilledButton.styleFrom(
                          minimumSize: const Size.fromHeight(54)),
                      onPressed: selected == null
                          ? null
                          : () {
                              if (count < 1 || count > 10000 || total < 1) {
                                setState(() =>
                                    error = 'Choose a valid coin amount.');
                                return;
                              }
                              if (withRequest && note.text.trim().isEmpty) {
                                setState(() => error =
                                    'Write your request, or turn it off.');
                                return;
                              }
                              if (total > widget.wallet) {
                                setState(() =>
                                    error = 'Add coins to send this gift.');
                                return;
                              }
                              Navigator.pop(
                                  context,
                                  LiveGiftSelection(selected!, count,
                                      withRequest ? note.text.trim() : ''));
                            },
                      icon: const Icon(Icons.card_giftcard_rounded),
                      label: Text(
                          'Send · ${UgxAmountFormatter.format(total)} coins')),
                ])),
      ));
}
