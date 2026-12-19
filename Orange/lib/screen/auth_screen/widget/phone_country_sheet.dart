import 'package:flutter/material.dart';
import 'package:phone_numbers_parser/phone_numbers_parser.dart';
import 'package:ketua_ui/screen/countries/countries_model.dart';
import 'package:ketua_ui/utils/asset_res.dart';
import 'package:ketua_ui/utils/color_res.dart';

class PhoneCountrySheet extends StatefulWidget {
  final String selectedCode;
  const PhoneCountrySheet({super.key, required this.selectedCode});
  static Future<List<Country>>? _countries;
  static Future<List<Country>> countries() =>
      _countries ??= parseCountries(filePath: AssetRes.countries);
  @override
  State<PhoneCountrySheet> createState() => _CountrySheetState();
}

class _CountrySheetState extends State<PhoneCountrySheet> {
  final search = TextEditingController();
  String query = '';
  @override
  void dispose() {
    search.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => SafeArea(
          child: Padding(
        padding:
            EdgeInsets.only(bottom: MediaQuery.viewInsetsOf(context).bottom),
        child: SizedBox(
            height: MediaQuery.sizeOf(context).height * .76,
            child: Column(children: [
              const SizedBox(height: 12),
              Container(
                  width: 36,
                  height: 4,
                  decoration: BoxDecoration(
                      color: ColorRes.borderDark,
                      borderRadius: BorderRadius.circular(5))),
              Padding(
                  padding: const EdgeInsets.fromLTRB(20, 14, 10, 0),
                  child: Row(children: [
                    const Expanded(
                        child: Text('Choose your country',
                            style: TextStyle(
                                fontSize: 22, fontWeight: FontWeight.w700))),
                    IconButton(
                        tooltip: 'Close country selector',
                        onPressed: () => Navigator.pop(context),
                        icon: const Icon(Icons.close_rounded))
                  ])),
              Padding(
                  padding: const EdgeInsets.fromLTRB(20, 12, 20, 12),
                  child: TextField(
                      controller: search,
                      onChanged: (v) =>
                          setState(() => query = v.toLowerCase().trim()),
                      textInputAction: TextInputAction.search,
                      decoration: const InputDecoration(
                          hintText: 'Search country or calling code',
                          prefixIcon: Icon(Icons.search_rounded)))),
              Expanded(
                  child: FutureBuilder<List<Country>>(
                      future: PhoneCountrySheet.countries(),
                      builder: (context, snapshot) {
                        if (snapshot.hasError)
                          return const Center(
                              child: Text(
                                  'Unable to load countries. Please reopen this list.'));
                        if (!snapshot.hasData)
                          return const Center(
                              child: CircularProgressIndicator());
                        const preferred = [
                          'UG',
                          'KE',
                          'TZ',
                          'RW',
                          'SS',
                          'ZA',
                          'GB',
                          'US'
                        ];
                        final supported =
                            IsoCode.values.map((v) => v.name).toSet();
                        final countries = snapshot.data!
                            .where((c) =>
                                supported.contains(c.countryCode) &&
                                (query.isEmpty ||
                                    '${c.countryName} ${c.phoneCode} ${c.countryCode}'
                                        .toLowerCase()
                                        .contains(query)))
                            .toList();
                        countries.sort((a, b) {
                          final ai = preferred.indexOf(a.countryCode),
                              bi = preferred.indexOf(b.countryCode);
                          if (query.isEmpty && (ai >= 0 || bi >= 0))
                            return (ai < 0 ? 999 : ai)
                                .compareTo(bi < 0 ? 999 : bi);
                          return a.countryName.compareTo(b.countryName);
                        });
                        if (countries.isEmpty)
                          return const Center(
                              child: Text('No countries match your search.'));
                        return ListView.builder(
                            itemCount: countries.length,
                            itemBuilder: (context, i) {
                              final c = countries[i];
                              return ListTile(
                                leading: CircleAvatar(
                                    radius: 19,
                                    backgroundColor: ColorRes.surfaceDark2,
                                    child: Text(c.countryCode,
                                        style: const TextStyle(
                                            fontSize: 12,
                                            color: ColorRes.textPrimaryDark,
                                            fontWeight: FontWeight.w700))),
                                title: Text(c.countryName),
                                subtitle: Text(c.phoneCode),
                                trailing: c.countryCode == widget.selectedCode
                                    ? const Icon(Icons.check_circle,
                                        color: ColorRes.ketuaAccent)
                                    : null,
                                onTap: () => Navigator.pop(context, c),
                              );
                            });
                      })),
            ])),
      ));
}
