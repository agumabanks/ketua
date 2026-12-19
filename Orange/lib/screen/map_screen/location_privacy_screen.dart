import 'dart:async';
import 'package:flutter/material.dart';
import 'package:geolocator/geolocator.dart';
import 'package:flutter_map/flutter_map.dart';
import 'package:latlong2/latlong.dart';
import 'package:url_launcher/url_launcher.dart';
import 'package:ketua_ui/common/button/app_back_button.dart';
import 'package:ketua_ui/common/protected_content.dart';
import 'package:ketua_ui/screen/commerce/commerce_api.dart';
import 'package:ketua_ui/service/session_manager.dart';

class LocationPrivacyScreen extends StatefulWidget {
  const LocationPrivacyScreen({super.key});
  @override
  State<LocationPrivacyScreen> createState() => _LocationPrivacyScreenState();
}
class _LocationPrivacyScreenState extends State<LocationPrivacyScreen>
    with WidgetsBindingObserver {
  final owner = SessionManager.instance.getUserID();
  Map<String, dynamic> data = {'ghost_mode': true, 'friends': []};
  bool busy = false, loading = true, publishing = false, reading = false;
  int revision = 0;
  String? error;
  Timer? refresh;
  DateTime? lastFix;
  bool get ghost => data['ghost_mode'] != false;
  List<Map<String, dynamic>> get friends => (data['friends'] as List? ?? [])
      .map((e) => Map<String, dynamic>.from(e)).toList();
  List<Map<String, dynamic>> get located => friends.where((f) {
    final l=f['location'];
    final at=l is Map ? DateTime.tryParse('${l['updated_at']}') : null;
    return !ghost && f['active']==true && at!=null &&
        DateTime.now().difference(at).abs()<const Duration(minutes: 15);
  }).toList();
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    load();
    refresh = Timer.periodic(const Duration(seconds: 5), (_) {
      if (!ghost && WidgetsBinding.instance.lifecycleState == AppLifecycleState.resumed &&
          ModalRoute.of(context)?.isCurrent == true) load();
    });
  }
  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) load(); else hideLocations();
  }
  void hideLocations() {
    revision++;
    data = {...data, 'friends': friends.map((f) => {...f, 'location': null}).toList()};
    if (mounted) setState(() {});
  }
  Future<void> load() async {
    if (reading || busy) return;
    reading = true;
    final requestRevision = revision;
    try {
      final r = await commerceRequest('privacy/location').timeout(const Duration(seconds: 10));
      if (r['status'] != true) throw StateError('Unavailable');
      if (!mounted || requestRevision != revision || owner != SessionManager.instance.getUserID() ||
          WidgetsBinding.instance.lifecycleState != AppLifecycleState.resumed) return;
      setState(() { data = Map<String, dynamic>.from(r['data']); loading = false; error = null; });
      unawaited(publish());
    } catch (_) {
      if (mounted && requestRevision == revision) { hideLocations(); setState(() { loading = false; error = 'Connect to refresh. Locations are hidden until then.'; }); }
    } finally { reading = false; }
  }
  Future<void> publish() async {
    if (ghost || publishing || WidgetsBinding.instance.lifecycleState != AppLifecycleState.resumed ||
        ModalRoute.of(context)?.isCurrent != true || !friends.any((f) => f['active'] == true) ||
        (lastFix != null && DateTime.now().difference(lastFix!) < const Duration(seconds: 30))) return;
    publishing = true;
    try {
      if (!await Geolocator.isLocationServiceEnabled()) throw StateError('Turn on location services to share your area.');
      var permission = await Geolocator.checkPermission();
      if (permission == LocationPermission.denied) permission = await Geolocator.requestPermission();
      if (permission == LocationPermission.denied || permission == LocationPermission.deniedForever) throw StateError('Allow location access to share your area.');
      final position = await Geolocator.getCurrentPosition(locationSettings:
          const LocationSettings(accuracy: LocationAccuracy.low, timeLimit: Duration(seconds: 12)));
      if (!mounted || ghost || owner != SessionManager.instance.getUserID() ||
          WidgetsBinding.instance.lifecycleState != AppLifecycleState.resumed ||
          ModalRoute.of(context)?.isCurrent != true) return;
      final r = await commerceRequest('privacy/location/update', body: {
        'latitude': position.latitude, 'longitude': position.longitude,
      }).timeout(const Duration(seconds: 10));
      if (r['status'] != true) throw StateError('Could not refresh your shared area.');
      lastFix = DateTime.now();
    } catch (e) {
      lastFix = DateTime.now();
      if (mounted) setState(() => error = e is StateError ? '${e.message}' : 'Could not refresh your location.');
    } finally { publishing = false; }
  }
  Future<void> change(String action, Map<String, dynamic> body) async {
    if (busy) return;
    setState(() => busy = true);
    hideLocations();
    try {
      final r = await commerceRequest('privacy/location/$action', body: body).timeout(const Duration(seconds: 12));
      if (r['status'] != true) throw StateError(r['message'] ?? 'Could not save.');
      if (!mounted || owner != SessionManager.instance.getUserID()) return;
      setState(() { data = Map<String, dynamic>.from(r['data']); error = null; lastFix = null; });
      unawaited(publish());
    } catch (_) {
      if (mounted) setState(() => error = 'Could not confirm the change. Please retry.');
    } finally { if (mounted) setState(() => busy = false); }
  }
  String status(Map<String, dynamic> f) => f['location'] is Map
    ? (f['distance_km'] != null ? 'Within ${f['distance_km']} km · updated recently' : 'Approximate area shared · updated recently') : f['active'] == true
    ? 'Waiting for a fresh location' : f['sharing_by_me'] == true
    ? 'Waiting for them to share too' : f['sharing_by_them'] == true
    ? 'They asked to share with you' : 'Not sharing';
  LatLng point(Map<String, dynamic> f) => LatLng(
      (f['location']['latitude'] as num).toDouble(),
      (f['location']['longitude'] as num).toDouble());
  @override
  void dispose() {
    refresh?.cancel(); WidgetsBinding.instance.removeObserver(this); super.dispose();
  }
  @override
  Widget build(BuildContext context) {
    final locations=located;
    return ProtectedContent(enabled: locations.isNotEmpty, child: Scaffold(
      appBar: AppBar(leading: const AppBackButton(), title: const Text('Location sharing')),
      body: RefreshIndicator(onRefresh: load, child: ListView(
        physics: const AlwaysScrollableScrollPhysics(), padding: const EdgeInsets.all(20), children: [
          Icon(ghost ? Icons.visibility_off_outlined : Icons.people_outline, size: 48),
          const SizedBox(height: 16),
          Text(ghost ? 'Your location is hidden' : 'Choose who you share with',
            style: const TextStyle(fontSize: 24, fontWeight: FontWeight.w700)),
          const SizedBox(height: 12),
          const Text('Both people must agree. Your approximate area updates while this screen is open.'),
          const SizedBox(height: 16),
          SwitchListTile.adaptive(contentPadding: EdgeInsets.zero, title: const Text('Ghost Mode'),
            subtitle: Text(ghost ? 'On · location sharing is off' : 'Off · mutual permission still required'),
            value: ghost, onChanged: busy ? null : (v) => change('ghost', {'enabled': v})),
          if (loading || busy) const LinearProgressIndicator(),
          if (error != null) Padding(padding: const EdgeInsets.symmetric(vertical: 12), child: Text(error!)),
          if (locations.isNotEmpty) Padding(padding: const EdgeInsets.symmetric(vertical: 16), child:
            ClipRRect(borderRadius: BorderRadius.circular(20), child: SizedBox(height: 270, child:
              FlutterMap(key: ValueKey(locations.map((f)=>f['id']).join(',')),
                options: MapOptions(initialCenter: point(locations.first), initialZoom: 12, minZoom: 3, maxZoom: 16),
                children: [
                  TileLayer(urlTemplate: '${data['tile_url'] ?? 'https://tile.openstreetmap.org/{z}/{x}/{y}.png'}',
                    userAgentPackageName: 'com.sanyu.ketua', panBuffer: 0, keepBuffer: 1),
                  CircleLayer(circles: locations.map((f)=>CircleMarker(point: point(f), radius: 900,
                    useRadiusInMeter: true, color: Colors.pinkAccent.withValues(alpha: .15),
                    borderColor: Colors.pinkAccent, borderStrokeWidth: 1)).toList()),
                  MarkerLayer(markers: locations.map((f)=>Marker(point: point(f), width: 150, height: 55,
                    child: Semantics(label: '${f['name']} · approximate area', child:
                      Column(mainAxisSize: MainAxisSize.min, children: [
                        const Icon(Icons.location_on, color: Colors.pinkAccent, size: 30),
                        Text('${f['name']}', maxLines: 1, overflow: TextOverflow.ellipsis,
                          style: const TextStyle(color: Colors.black, backgroundColor: Colors.white)),
                      ])))).toList()),
                  SimpleAttributionWidget(source: const Text('OpenStreetMap contributors', style: TextStyle(fontSize: 10)),
                    onTap: () => launchUrl(Uri.parse('https://www.openstreetmap.org/copyright'))),
                ],
              )))),
          if (!loading && friends.isEmpty) const Padding(padding: EdgeInsets.symmetric(vertical: 24),
            child: Text('Your mutual connections will appear here.')),
          if (!ghost) ...friends.map((f) => Card(child: SwitchListTile.adaptive(
            title: Text('${f['name']}'), subtitle: Text(status(f)), value: f['sharing_by_me'] == true,
            onChanged: busy ? null : (v) => change('share', {'user_id': f['id'], 'enabled': v})))),
          const SizedBox(height: 12),
          const Text('Shared locations expire after 15 minutes without an update. Turn on Ghost Mode to stop sharing.'),
        ],
      )),
    ));
  }
}
