import 'dart:async';
import 'package:connectivity_plus/connectivity_plus.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:ketua_ui/common/connection_gate.dart';
import 'package:ketua_ui/service/connection_monitor.dart';

void main() {
  test('Wi-Fi without reachability is not reported as internet', () async {
    final monitor = ConnectionMonitor(
        interfaces: () async => [ConnectivityResult.wifi],
        probe: () async => false,
        changes: const Stream.empty());
    addTearDown(monitor.dispose);
    await monitor.check();
    await monitor.check();
    expect(monitor.health, ConnectionHealth.unreachable);
  });
  test('a successful retry restores the online state', () async {
    var connected = false;
    final monitor = ConnectionMonitor(
        interfaces: () async =>
            connected ? [ConnectivityResult.mobile] : [ConnectivityResult.none],
        probe: () async => true,
        changes: const Stream.empty());
    addTearDown(monitor.dispose);
    await monitor.check();
    expect(monitor.health, ConnectionHealth.noNetwork);
    connected = true;
    await monitor.check();
    expect(monitor.health, ConnectionHealth.online);
  });
  test('overlapping checks share one probe', () async {
    final result = Completer<bool>();
    var probes = 0;
    final monitor = ConnectionMonitor(
        interfaces: () async => [ConnectivityResult.wifi],
        probe: () {
          probes++;
          return result.future;
        },
        changes: const Stream.empty());
    addTearDown(monitor.dispose);
    final first = monitor.check();
    final second = monitor.check();
    await Future<void>.delayed(Duration.zero);
    expect(probes, 1);
    result.complete(true);
    await Future.wait([first, second]);
  });
  testWidgets('offline screen preserves a draft underneath and restores it',
      (t) async {
    final events = StreamController<List<ConnectivityResult>>();
    var network = [ConnectivityResult.wifi];
    final monitor = ConnectionMonitor(
        interfaces: () async => network,
        probe: () async => true,
        changes: events.stream);
    final draft = TextEditingController(text: 'Keep this draft');
    addTearDown(draft.dispose);
    addTearDown(monitor.dispose);
    addTearDown(events.close);
    await t.pumpWidget(MaterialApp(
        home: ConnectionGate(
            monitor: monitor,
            child: Scaffold(body: TextField(controller: draft)))));
    await t.pumpAndSettle();
    network = [ConnectivityResult.none];
    events.add(network);
    await monitor.check();
    await t.pump();
    await t.pump();
    expect(find.text('No internet connection'), findsOneWidget);
    expect(draft.text, 'Keep this draft');
    network = [ConnectivityResult.wifi];
    events.add(network);
    await t.pumpAndSettle();
    expect(find.text('No internet connection'), findsNothing);
    expect(find.text('Keep this draft'), findsOneWidget);
    await t.pumpWidget(const SizedBox());
  });
}
