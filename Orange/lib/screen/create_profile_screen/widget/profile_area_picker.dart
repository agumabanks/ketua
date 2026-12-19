import 'package:flutter/material.dart';
import 'package:ketua_ui/screen/countries/countries_model.dart';
import 'package:ketua_ui/utils/asset_res.dart';

class ProfileArea {
  final String country, district, town;
  const ProfileArea(this.country, this.district, this.town);
}

class ProfileAreaCard extends StatelessWidget {
  final TextEditingController country, district, town;
  final bool locating;
  final String? message;
  final Future<void> Function() detect;
  final void Function(ProfileArea) select;
  const ProfileAreaCard(
      {super.key,
      required this.country,
      required this.district,
      required this.town,
      required this.locating,
      this.message,
      required this.detect,
      required this.select});
  Future<void> choose(BuildContext context) async {
    final area = await showModalBottomSheet<ProfileArea>(
        context: context,
        isScrollControlled: true,
        useSafeArea: true,
        backgroundColor: const Color(0xFF211C29),
        shape: const RoundedRectangleBorder(
            borderRadius: BorderRadius.vertical(top: Radius.circular(28))),
        builder: (_) => ProfileAreaPicker(
            initial: ProfileArea(country.text, district.text, town.text)));
    if (area != null) select(area);
  }

  @override
  Widget build(BuildContext context) {
    final complete = [country.text, district.text, town.text]
        .every((s) => s.trim().isNotEmpty);
    return Container(
        padding: const EdgeInsets.all(20),
        decoration: BoxDecoration(
            color: const Color(0xFF211C29),
            borderRadius: BorderRadius.circular(24)),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          const Row(children: [
            Icon(Icons.near_me_outlined, color: Color(0xFFF4B7C9)),
            SizedBox(width: 10),
            Expanded(
                child: Text('Where do you live?',
                    style:
                        TextStyle(fontSize: 22, fontWeight: FontWeight.w700)))
          ]),
          const SizedBox(height: 10),
          const Text('Choose your area to meet people nearby.',
              style: TextStyle(color: Colors.white70)),
          const SizedBox(height: 18),
          if (complete)
            Padding(
                padding: const EdgeInsets.only(bottom: 16),
                child: Row(children: [
                  const Icon(Icons.check_circle_rounded,
                      color: Color(0xFF9AD7BA), size: 20),
                  const SizedBox(width: 10),
                  Expanded(
                      child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                        Text(town.text,
                            style: const TextStyle(
                                fontSize: 18, fontWeight: FontWeight.w700)),
                        Text('${district.text}, ${country.text}',
                            style: const TextStyle(color: Colors.white60))
                      ])),
                  IconButton(
                      tooltip: 'Change area',
                      onPressed: locating ? null : () => choose(context),
                      icon: const Icon(Icons.edit_outlined, size: 20)),
                ])),
          SizedBox(
              width: double.infinity,
              child: FilledButton.icon(
                  onPressed: locating ? null : detect,
                  style: FilledButton.styleFrom(
                      minimumSize: const Size.fromHeight(52)),
                  icon: locating
                      ? const SizedBox(
                          width: 18,
                          height: 18,
                          child: CircularProgressIndicator(strokeWidth: 2))
                      : const Icon(Icons.my_location_rounded, size: 20),
                  label: Text(
                      locating ? 'Finding your area…' : 'Use my location'))),
          if (!complete)
            Padding(
                padding: const EdgeInsets.only(top: 10),
                child: SizedBox(
                    width: double.infinity,
                    child: OutlinedButton(
                        onPressed: locating ? null : () => choose(context),
                        style: OutlinedButton.styleFrom(
                            minimumSize: const Size.fromHeight(48)),
                        child: const Text('Choose my area')))),
          if (message != null)
            Padding(
                padding: const EdgeInsets.only(top: 12),
                child: Text(message!,
                    style:
                        const TextStyle(fontSize: 13, color: Colors.white70))),
          const SizedBox(height: 14),
          const Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Icon(Icons.lock_outline, size: 15, color: Colors.white54),
            SizedBox(width: 6),
            Expanded(
                child: Text('Your exact location stays private.',
                    style: TextStyle(color: Colors.white54, fontSize: 12)))
          ]),
        ]));
  }
}

class ProfileAreaPicker extends StatefulWidget {
  final ProfileArea initial;
  const ProfileAreaPicker({super.key, required this.initial});
  @override
  State<ProfileAreaPicker> createState() => _AreaPickerState();
}

class _AreaPickerState extends State<ProfileAreaPicker> {
  static Future<({List<Country> countries, List<CountryState> districts})>?
      _catalog;
  final search = TextEditingController(), town = TextEditingController();
  List<Country> countries = [];
  List<CountryState> districts = [];
  String country = '', countryCode = '', district = '';
  int step = 0;
  bool loading = true;
  String? error;
  @override
  void initState() {
    super.initState();
    town.text = widget.initial.town;
    load();
  }

  static Future<({List<Country> countries, List<CountryState> districts})>
      readCatalog() async {
    return (
      countries: await parseCountries(filePath: AssetRes.countries),
      districts: await parseStates(filePath: AssetRes.states)
    );
  }

  Future<void> load() async {
    try {
      final data = await (_catalog ??= readCatalog());
      if (!mounted) return;
      setState(() {
        countries = data.countries
          ..sort((a, b) => a.countryName.compareTo(b.countryName));
        districts = data.districts;
        final saved = countries
            .where((c) =>
                c.countryName.toLowerCase() ==
                widget.initial.country.toLowerCase())
            .firstOrNull;
        // The phone entry starts in Uganda; offer that choice without requiring GPS.
        final initial =
            saved ?? countries.where((c) => c.countryCode == 'UG').firstOrNull;
        if (initial != null) {
          country = initial.countryName;
          countryCode = initial.countryCode;
          step = 1;
        }
        district = widget.initial.district;
        loading = false;
        error = null;
      });
    } catch (_) {
      _catalog = null;
      if (mounted)
        setState(() {
          loading = false;
          error = 'Could not open the area list.';
        });
    }
  }

  @override
  void dispose() {
    search.dispose();
    town.dispose();
    super.dispose();
  }

  void go(int value) {
    setState(() {
      step = value;
      search.clear();
    });
  }

  @override
  Widget build(BuildContext context) {
    final query = search.text.trim().toLowerCase();
    final countryRows = countries
        .where((c) => c.countryName.toLowerCase().contains(query))
        .toList();
    final districtRows = districts
        .where((d) =>
            d.countryCode == countryCode &&
            (countryCode != 'UG' || d.name.endsWith('District')) &&
            d.name.toLowerCase().contains(query))
        .toList()
      ..sort((a, b) => a.name.compareTo(b.name));
    return Padding(
        padding:
            EdgeInsets.only(bottom: MediaQuery.viewInsetsOf(context).bottom),
        child: SizedBox(
            height: MediaQuery.sizeOf(context).height * .78,
            child: Column(children: [
              Padding(
                  padding: const EdgeInsets.fromLTRB(20, 12, 12, 8),
                  child: Row(children: [
                    if (step > 0)
                      IconButton(
                          tooltip: 'Previous step',
                          onPressed: () => go(step - 1),
                          icon: const Icon(Icons.arrow_back)),
                    Expanded(
                        child: Text(
                            [
                              'Choose country',
                              'Choose district',
                              'Your town or area'
                            ][step],
                            style: const TextStyle(
                                fontSize: 22, fontWeight: FontWeight.w700))),
                    IconButton(
                        tooltip: 'Close area picker',
                        onPressed: () => Navigator.pop(context),
                        icon: const Icon(Icons.close))
                  ])),
              Padding(
                  padding: const EdgeInsets.symmetric(horizontal: 24),
                  child: Row(children: [
                    for (var i = 0; i < 3; i++)
                      Expanded(
                          child: Padding(
                              padding:
                                  const EdgeInsets.symmetric(horizontal: 3),
                              child: Container(
                                  height: 3,
                                  decoration: BoxDecoration(
                                      color: i <= step
                                          ? const Color(0xFFF4B7C9)
                                          : Colors.white12,
                                      borderRadius: BorderRadius.circular(2)))))
                  ])),
              if (step > 0)
                Padding(
                    padding: const EdgeInsets.fromLTRB(24, 6, 24, 4),
                    child: Align(
                        alignment: Alignment.centerLeft,
                        child: TextButton.icon(
                            onPressed: () => go(0),
                            icon: const Icon(Icons.public, size: 16),
                            label: Text(step == 1
                                ? '$country · Change'
                                : '$district, $country')))),
              if (loading)
                const Expanded(
                    child: Center(child: CircularProgressIndicator()))
              else if (error != null)
                Expanded(
                    child: Center(
                        child: TextButton(
                            onPressed: load,
                            child: Text('$error Tap to retry.'))))
              else if (step < 2) ...[
                Padding(
                    padding: const EdgeInsets.all(20),
                    child: TextField(
                        controller: search,
                        onChanged: (_) => setState(() {}),
                        decoration: InputDecoration(
                            hintText: step == 0
                                ? 'Search country'
                                : 'Search district',
                            prefixIcon: const Icon(Icons.search),
                            border: OutlineInputBorder(
                                borderRadius: BorderRadius.circular(16))))),
                Expanded(
                    child: ListView.builder(
                        itemCount: step == 0
                            ? countryRows.length
                            : districtRows.length,
                        itemBuilder: (_, i) => ListTile(
                            contentPadding:
                                const EdgeInsets.symmetric(horizontal: 24),
                            title: Text(step == 0
                                ? countryRows[i].countryName
                                : districtRows[i]
                                    .name
                                    .replaceAll(' District', '')),
                            trailing: const Icon(Icons.chevron_right, size: 20),
                            onTap: () {
                              if (step == 0) {
                                final c = countryRows[i];
                                setState(() {
                                  country = c.countryName;
                                  countryCode = c.countryCode;
                                  district = '';
                                  town.clear();
                                });
                                go(1);
                              } else {
                                final d = districtRows[i];
                                if (district != d.name) town.clear();
                                setState(() => district = d.name);
                                go(2);
                              }
                            }))),
                if (step == 1)
                  Padding(
                      padding: const EdgeInsets.fromLTRB(20, 0, 20, 16),
                      child: TextButton(
                          onPressed: () => showManualDistrict(context),
                          child: const Text('My district is not listed'))),
              ] else
                Expanded(
                    child:
                        ListView(padding: const EdgeInsets.all(24), children: [
                  const Text('What town or area are you in?',
                      style:
                          TextStyle(fontSize: 18, fontWeight: FontWeight.w600)),
                  const SizedBox(height: 16),
                  TextField(
                      controller: town,
                      textCapitalization: TextCapitalization.words,
                      maxLength: 100,
                      onChanged: (_) => setState(() {}),
                      decoration: InputDecoration(
                          labelText: 'Town / area',
                          hintText: 'e.g. Kira',
                          border: OutlineInputBorder(
                              borderRadius: BorderRadius.circular(16)))),
                  const SizedBox(height: 12),
                  Wrap(children: [
                    ActionChip(
                        label:
                            Text('Use ${district.replaceAll(' District', '')}'),
                        onPressed: () => setState(() =>
                            town.text = district.replaceAll(' District', '')))
                  ]),
                  const SizedBox(height: 24),
                  SizedBox(
                      width: double.infinity,
                      child: FilledButton(
                          onPressed: town.text.trim().isEmpty
                              ? null
                              : () => Navigator.pop(
                                  context,
                                  ProfileArea(
                                      country, district, town.text.trim())),
                          style: FilledButton.styleFrom(
                              minimumSize: const Size.fromHeight(52)),
                          child: const Text('Use this area'))),
                ])),
            ])));
  }

  Future<void> showManualDistrict(BuildContext context) async {
    final input = TextEditingController();
    final value = await showDialog<String>(
        context: context,
        builder: (c) => AlertDialog(
                title: const Text('Your district or region'),
                content: TextField(
                    controller: input,
                    maxLength: 100,
                    textCapitalization: TextCapitalization.words),
                actions: [
                  TextButton(
                      onPressed: () => Navigator.pop(c),
                      child: const Text('Cancel')),
                  FilledButton(
                      onPressed: () {
                        if (input.text.trim().isNotEmpty)
                          Navigator.pop(c, input.text.trim());
                      },
                      child: const Text('Continue'))
                ]));
    // The dialog's closing animation still owns its field for this frame.
    if (value != null && mounted) {
      setState(() => district = value);
      go(2);
    }
    await Future<void>.delayed(const Duration(milliseconds: 300));
    input.dispose();
  }
}
