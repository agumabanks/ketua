import 'dart:convert';
import 'package:ketua_ui/service/session_manager.dart';

/// Short-lived metadata only. Payment grants, likes identities and media never
/// enter this cache. Server checks still run for every purchase and admission.
class PageDataCache {
  static final instance = PageDataCache();
  final _data = <String, ({DateTime at, Map<String, dynamic> data})>{};
  final _pending = <String, Future<Map<String, dynamic>>>{};
  String? _session;
  static const allowed = {'inbox', 'live_catalog', 'my_services'};
  String _key(String name) {
    if (!allowed.contains(name))
      throw ArgumentError('This page cannot be cached');
    final s = SessionManager.instance;
    final identity = '${s.getUserID()}:${s.getAuthToken()}';
    if (_session != identity) {
      _data.clear();
      _pending.clear();
      _session = identity;
    }
    return '$identity/$name';
  }

  Map<String, dynamic> _copy(Map<String, dynamic> data) =>
      jsonDecode(jsonEncode(data)) as Map<String, dynamic>;
  Map<String, dynamic>? peek(String name) {
    final entry = _data[_key(name)];
    return entry == null ||
            DateTime.now().difference(entry.at) > const Duration(seconds: 30)
        ? null
        : _copy(entry.data);
  }

  void invalidate(String name) => _data.remove(_key(name));
  Future<Map<String, dynamic>> load(
      String name, Future<Map<String, dynamic>> Function() fetch,
      {bool refresh = false}) async {
    final key = _key(name);
    final existing = _pending[key];
    if (existing != null) return _copy(await existing);
    final saved = refresh ? null : peek(name);
    if (saved != null) return saved;
    final future = fetch();
    _pending[key] = future;
    try {
      final result = await future;
      if (result['status'] == true && key == _key(name))
        _data[key] = (at: DateTime.now(), data: _copy(result));
      return _copy(result);
    } finally {
      if (identical(_pending[key], future)) _pending.remove(key);
    }
  }
}
