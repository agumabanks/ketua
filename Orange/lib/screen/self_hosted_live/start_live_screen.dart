import 'dart:io';
import 'package:image_picker/image_picker.dart';
import 'package:ketua_ui/service/event_cover_service.dart';
import 'package:flutter/material.dart';
import 'package:ketua_ui/common/button/app_back_button.dart';
import 'package:ketua_ui/screen/commerce/ugx_amount_formatter.dart';

class StartLiveScreen extends StatefulWidget {
  const StartLiveScreen({super.key});
  @override
  State<StartLiveScreen> createState() => _StartLiveState();
}

class _StartLiveState extends State<StartLiveScreen> {
  final title = TextEditingController();
  final amount = TextEditingController();
  final form = GlobalKey<FormState>();
  bool vip = false, ticketed = false, unlisted = false;
  XFile? cover;
  @override
  void dispose() {
    title.dispose();
    amount.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => Scaffold(
        appBar: AppBar(
            leading: const AppBackButton(), title: const Text('Your stage')),
        bottomNavigationBar: SafeArea(
            minimum: const EdgeInsets.fromLTRB(24, 12, 24, 12),
            child: FilledButton.icon(
                style: FilledButton.styleFrom(
                    minimumSize: const Size.fromHeight(56)),
                onPressed: () {
                  if (form.currentState!.validate())
                    Navigator.pop(context, <String, dynamic>{
                      'title': title.text.trim(),
                      if (cover != null) '_cover': cover,
                      'private': vip,
                      'unlisted': unlisted,
                      'amount_minor': (ticketed || vip)
                          ? UgxAmountFormatter.parse(amount.text)
                          : 0
                    });
                },
                icon: const Icon(Icons.videocam_rounded),
                label: const Text('Go live'))),
        body: SafeArea(
            child: Form(
                key: form,
                child: ListView(
                    padding: const EdgeInsets.fromLTRB(24, 16, 24, 32),
                    children: [
                      Container(
                          padding: const EdgeInsets.all(24),
                          decoration: BoxDecoration(
                              borderRadius: BorderRadius.circular(28),
                              gradient: const LinearGradient(colors: [
                                Color(0xFF492738),
                                Color(0xFF211E35)
                              ])),
                          child: const Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Icon(Icons.sensors_rounded,
                                    color: Color(0xFFFFB6CF), size: 32),
                                SizedBox(height: 20),
                                Text('Make it a moment.',
                                    style: TextStyle(
                                        fontSize: 30,
                                        fontWeight: FontWeight.w800)),
                                SizedBox(height: 8),
                                Text('Go live. Connect. Earn gifts.',
                                    style: TextStyle(color: Colors.white70)),
                              ])),
                      const SizedBox(height: 16),
                      if (cover != null)
                        ClipRRect(
                            borderRadius: BorderRadius.circular(20),
                            child: Image.file(File(cover!.path),
                                height: 140,
                                width: double.infinity,
                                fit: BoxFit.cover,
                                cacheWidth: 900)),
                      OutlinedButton.icon(
                          onPressed: () async {
                            final f = await pickEventCover();
                            if (f != null && mounted) setState(() => cover = f);
                          },
                          icon: const Icon(Icons.add_photo_alternate_outlined),
                          label: Text(cover == null
                              ? 'Add cover photo'
                              : 'Change cover photo')),
                      const Text('Tasteful covers appear after review.',
                          style:
                              TextStyle(fontSize: 11, color: Colors.white60)),
                      const SizedBox(height: 20),
                      TextFormField(
                          controller: title,
                          maxLength: 120,
                          textCapitalization: TextCapitalization.sentences,
                          decoration: const InputDecoration(
                              labelText: 'What’s happening?',
                              hintText: 'Give your live a title',
                              border: OutlineInputBorder()),
                          validator: (v) => (v ?? '').trim().isEmpty
                              ? 'Add a title for your live.'
                              : null),
                      const SizedBox(height: 16),
                      SwitchListTile.adaptive(
                          contentPadding: EdgeInsets.zero,
                          title: const Text('Only people with the link'),
                          subtitle: Text(unlisted
                              ? 'Hidden from Live now and VIP lists.'
                              : 'Your live appears in Live now.'),
                          value: unlisted,
                          onChanged: (value) =>
                              setState(() => unlisted = value)),
                      const SizedBox(height: 16),
                      const Text('Who can join?',
                          style: TextStyle(
                              fontWeight: FontWeight.w700, fontSize: 18)),
                      const SizedBox(height: 12),
                      SegmentedButton<bool>(
                          segments: const [
                            ButtonSegment(
                                value: false,
                                label: Text('Everyone'),
                                icon: Icon(Icons.public)),
                            ButtonSegment(
                                value: true,
                                label: Text('VIP'),
                                icon: Icon(Icons.diamond_outlined))
                          ],
                          selected: {
                            vip
                          },
                          onSelectionChanged: (v) => setState(() {
                                vip = v.first;
                                if (vip) ticketed = true;
                              })),
                      Padding(
                          padding: const EdgeInsets.symmetric(vertical: 12),
                          child: Text(
                              vip
                                  ? (unlisted
                                      ? 'Anyone with the link and a ticket can join.'
                                      : 'Set your price. Anyone with a ticket can join.')
                                  : (unlisted
                                      ? 'Only people with your link can open this live.'
                                      : 'People can find you in Events & Tickets.'),
                              style: const TextStyle(color: Colors.white60))),
                      SwitchListTile.adaptive(
                          contentPadding: EdgeInsets.zero,
                          title: const Text('Ticketed entry'),
                          subtitle: Text(ticketed
                              ? 'One ticket. Rejoin this live anytime.'
                              : 'Free to watch. Gifts welcome.'),
                          value: ticketed || vip,
                          onChanged:
                              vip ? null : (v) => setState(() => ticketed = v)),
                      if (ticketed || vip)
                        Padding(
                            padding: const EdgeInsets.only(top: 12),
                            child: TextFormField(
                                controller: amount,
                                keyboardType: TextInputType.number,
                                inputFormatters: [UgxAmountFormatter()],
                                decoration: const InputDecoration(
                                    labelText: 'Ticket price',
                                    prefixText: 'UGX ',
                                    border: OutlineInputBorder()),
                                validator: (v) {
                                  final n = UgxAmountFormatter.parse(v ?? '');
                                  return n == null || n < 1 || n > 1000000
                                      ? 'Enter UGX 1–1,000,000.'
                                      : null;
                                })),
                      const SizedBox(height: 28),
                      const Row(children: [
                        Icon(Icons.schedule, size: 18, color: Colors.white60),
                        SizedBox(width: 8),
                        Expanded(
                            child: Text('Up to 2 hours · gifts are optional',
                                style: TextStyle(
                                    color: Colors.white60, fontSize: 12)))
                      ]),
                      const SizedBox(height: 20),
                    ]))),
      );
}
