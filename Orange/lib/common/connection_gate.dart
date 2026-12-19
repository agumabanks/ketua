import 'package:flutter/material.dart';
import 'package:ketua_ui/service/connection_monitor.dart';

/// Keep the navigator and unconfirmed purchases mounted while offline.
class ConnectionGate extends StatefulWidget {
  final Widget child;
  final ConnectionMonitor? monitor;
  const ConnectionGate({super.key, required this.child, this.monitor});
  @override
  State<ConnectionGate> createState() => _ConnectionGateState();
}

class _ConnectionGateState extends State<ConnectionGate>
    with WidgetsBindingObserver {
  ConnectionMonitor get monitor => widget.monitor ?? ConnectionMonitor.instance;
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    monitor.start();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) {
      monitor.start();
      monitor.check();
    } else if (state == AppLifecycleState.paused) {
      monitor.suspend();
    }
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    monitor.suspend();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => AnimatedBuilder(
      animation: monitor,
      builder: (context, _) => Stack(fit: StackFit.expand, children: [
            widget.child,
            if (monitor.health != ConnectionHealth.online)
              Positioned.fill(
                  child: BlockSemantics(
                      child: Material(
                          color: const Color(0xFF101019),
                          child: SafeArea(
                              child: Center(
                                  child: SingleChildScrollView(
                                      padding: const EdgeInsets.all(28),
                                      child: Column(
                                          mainAxisSize: MainAxisSize.min,
                                          children: [
                                            Container(
                                                width: 108,
                                                height: 108,
                                                decoration: BoxDecoration(
                                                    shape: BoxShape.circle,
                                                    gradient:
                                                        const LinearGradient(
                                                            colors: [
                                                          Color(0xFF473049),
                                                          Color(0xFF222338)
                                                        ]),
                                                    border: Border.all(
                                                        color: const Color(
                                                            0x44FFABC9))),
                                                child: const Icon(
                                                    Icons.wifi_off_rounded,
                                                    size: 44,
                                                    color: Color(0xFFFFB8D1))),
                                            const SizedBox(height: 28),
                                            Text(
                                                monitor.health ==
                                                        ConnectionHealth
                                                            .noNetwork
                                                    ? 'No internet connection'
                                                    : 'Connection interrupted',
                                                textAlign: TextAlign.center,
                                                style: const TextStyle(
                                                    fontSize: 26,
                                                    fontWeight:
                                                        FontWeight.w800)),
                                            const SizedBox(height: 12),
                                            const Text(
                                                'Check your connection. We’ll bring you back to the same screen.',
                                                textAlign: TextAlign.center,
                                                style: TextStyle(
                                                    color: Colors.white60,
                                                    height: 1.5)),
                                            const SizedBox(height: 28),
                                            FilledButton.icon(
                                                onPressed: monitor.checking
                                                    ? null
                                                    : monitor.check,
                                                style: FilledButton.styleFrom(
                                                    minimumSize:
                                                        const Size(220, 56)),
                                                icon: monitor.checking
                                                    ? const SizedBox(
                                                        width: 18,
                                                        height: 18,
                                                        child:
                                                            CircularProgressIndicator(
                                                                strokeWidth: 2))
                                                    : const Icon(
                                                        Icons.refresh_rounded),
                                                label: Text(monitor.checking
                                                    ? 'Checking…'
                                                    : 'Try again')),
                                          ]))))))),
          ]));
}
