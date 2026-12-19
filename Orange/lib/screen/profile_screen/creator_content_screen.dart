import 'dart:convert';
import 'dart:io';
import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;
import 'package:image_picker/image_picker.dart';
import 'package:ketua_ui/api_provider/api_provider.dart';
import 'package:ketua_ui/service/pending_operation_store.dart';
import 'package:ketua_ui/utils/const_res.dart';
import 'package:ketua_ui/screen/commerce/commerce_api.dart';

class CreatorContentScreen extends StatefulWidget {
  final List<dynamic> currencies;
  const CreatorContentScreen({super.key, required this.currencies});
  @override
  State<CreatorContentScreen> createState() => _CreatorContentState();
}

class _CreatorContentState extends State<CreatorContentScreen> {
  final title = TextEditingController(),
      description = TextEditingController(),
      price = TextEditingController();
  List<dynamic> items = [];
  XFile? media;
  bool busy = false;
  String? error;
  late String currency =
      widget.currencies.isEmpty ? 'UGX' : '${widget.currencies.first['code']}';
  @override
  void initState() {
    super.initState();
    load();
  }

  @override
  void dispose() {
    title.dispose();
    description.dispose();
    price.dispose();
    super.dispose();
  }

  Future<void> load() async {
    try {
      final result = await commerceRequest('creator/content/mine');
      if (result['status'] != true) throw StateError('Unavailable');
      if (mounted)
        setState(() {
          items = result['data'] ?? [];
          error = null;
        });
    } catch (_) {
      if (mounted)
        setState(() => error = 'Unable to load your submissions. Try again.');
    }
  }

  Future<void> pick(bool video) async {
    if (busy) return;
    setState(() => busy = true);
    try {
      final selected = video
          ? await ImagePicker().pickVideo(source: ImageSource.gallery)
          : await ImagePicker().pickImage(source: ImageSource.gallery);
      if (selected == null) return;
      if (await selected.length() > 25 * 1024 * 1024)
        throw StateError('Choose media up to 25 MB.');
      if (mounted)
        setState(() {
          media = selected;
          error = null;
        });
    } catch (_) {
      if (mounted)
        setState(() => error = 'Choose a JPEG, PNG, WebP or MP4 up to 25 MB.');
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  Future<void> submit() async {
    if (busy) return;
    final decimals = (widget.currencies
                .where((c) => c['code'] == currency)
                .firstOrNull?['decimals'] as num? ??
            0)
        .toInt();
    final typed = price.text.trim();
    final pattern = decimals == 0
        ? RegExp(r'^\d+$')
        : RegExp('^\\d+(?:\\.\\d{1,$decimals})?\$');
    final parts = typed.split('.');
    final minor = pattern.hasMatch(typed)
        ? int.tryParse(
            '${parts.first}${decimals == 0 ? '' : (parts.length > 1 ? parts[1] : '').padRight(decimals, '0')}')
        : null;
    if (title.text.trim().length < 2 ||
        description.text.trim().length < 10 ||
        minor == null ||
        minor < 1 ||
        minor > 1000000000 ||
        media == null) {
      setState(() => error =
          'Add a title, a description of at least 10 characters, a valid price and your original media.');
      return;
    }
    setState(() {
      busy = true;
      error = null;
    });
    final client = http.Client();
    try {
      final fields = {
        'title': title.text.trim(),
        'description': description.text.trim(),
        'currency_code': currency,
        'amount_minor': '$minor'
      };
      final pending =
          await PendingOperationStore.instance.acquire('creator-content', {
        ...fields,
        'file': media!.name,
        'size': await media!.length(),
        'modified': (await File(media!.path).lastModified()).toIso8601String()
      });
      final request = http.MultipartRequest(
          'POST', Uri.parse('${ConstRes.aBaseUrl}creator/content/submit'))
        ..followRedirects = false
        ..headers.addAll(ApiProvider().authHeaders())
        ..fields.addAll({...fields, 'request_key': pending.key})
        ..files.add(await http.MultipartFile.fromPath('media', media!.path,
            filename: media!.name));
      final response =
          await client.send(request).timeout(const Duration(seconds: 60));
      final result = jsonDecode(await response.stream
          .bytesToString()
          .timeout(const Duration(seconds: 30))) as Map<String, dynamic>;
      if (result['status'] != true)
        throw StateError('${result['message'] ?? 'Check your submission.'}');
      await PendingOperationStore.instance.complete(pending);
      if (!mounted) return;
      title.clear();
      description.clear();
      price.clear();
      media = null;
      ScaffoldMessenger.of(context)
          .showSnackBar(SnackBar(content: Text('${result['message']}')));
      await load();
    } catch (e) {
      if (mounted)
        setState(() => error = e is StateError
            ? '${e.message}'
            : 'Submission could not be confirmed. Your form is kept. Retry with the same media.');
    } finally {
      client.close();
      if (mounted) setState(() => busy = false);
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
        appBar: AppBar(title: const Text('Creator exclusives')),
        body: ListView(padding: const EdgeInsets.all(20), children: [
          const Text('Submit original content for Explore',
              style: TextStyle(fontSize: 24, fontWeight: FontWeight.bold)),
          const Text(
              'Your media stays private. An administrator reviews every submission before publication. Settled sales create held earnings; publication does not release money.'),
          if (error != null) TextButton(onPressed: load, child: Text(error!)),
          TextField(
              controller: title,
              enabled: !busy,
              maxLength: 120,
              decoration: const InputDecoration(labelText: 'Title')),
          TextField(
              controller: description,
              enabled: !busy,
              maxLength: 5000,
              maxLines: 3,
              decoration: const InputDecoration(labelText: 'Description')),
          DropdownButtonFormField<String>(
              initialValue: currency,
              items: [
                for (final c in widget.currencies)
                  DropdownMenuItem(
                      value: '${c['code']}', child: Text('${c['code']}'))
              ],
              onChanged: busy ? null : (v) => setState(() => currency = v!)),
          TextField(
              controller: price,
              enabled: !busy,
              keyboardType:
                  const TextInputType.numberWithOptions(decimal: true),
              decoration: InputDecoration(labelText: 'Price in $currency')),
          Wrap(spacing: 10, children: [
            OutlinedButton(
                onPressed: busy ? null : () => pick(false),
                child: const Text('Choose image')),
            OutlinedButton(
                onPressed: busy ? null : () => pick(true),
                child: const Text('Choose MP4'))
          ]),
          if (media != null) Text(media!.name),
          FilledButton(
              onPressed: busy ? null : submit,
              child: Text(busy ? 'Submitting…' : 'Submit for review')),
          const SizedBox(height: 24),
          const Text('My submissions',
              style: TextStyle(fontSize: 22, fontWeight: FontWeight.bold)),
          for (final item in items)
            ListTile(
                title: Text('${item['title']}'),
                subtitle: Text(
                    item['published'] == 1 || item['published'] == true
                        ? 'Published in Explore'
                        : 'Awaiting publication review')),
        ]),
      );
}
