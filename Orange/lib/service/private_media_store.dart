import 'dart:async';
import 'dart:io';
import 'dart:math';
import 'package:http/http.dart' as http;
import 'package:path_provider/path_provider.dart';
import 'package:ketua_ui/utils/const_res.dart';

class PrivateMediaStore {
  static const prefix = 'ketua_private_';

  /// Called before any private viewer can open after a process restart.
  static Future<void> cleanup({Directory? directory}) async {
    final dir = directory ?? await getTemporaryDirectory();
    await for (final entry in dir.list()) {
      if (entry is File && entry.uri.pathSegments.last.startsWith(prefix)) {
        await entry.delete();
      }
    }
  }

  static Future<File> download(Uri uri, Map<String, String> headers,
      {http.Client? client,
      Directory? directory,
      int maxBytes = 26 * 1024 * 1024}) async {
    final origin = Uri.parse(ConstRes.aBaseUrl);
    if (uri.scheme != 'https' ||
        uri.host != origin.host ||
        uri.port != origin.port ||
        uri.userInfo.isNotEmpty) {
      throw StateError('Invalid private media address');
    }
    final transport = client ?? http.Client();
    final dir = directory ?? await getTemporaryDirectory();
    final file = File(
        '${dir.path}/$prefix${DateTime.now().microsecondsSinceEpoch}_${Random.secure().nextInt(1 << 32)}.media');
    final elapsed = Stopwatch()..start();
    StreamIterator<List<int>>? chunks;
    IOSink? sink;
    var complete = false;
    try {
      final request = http.Request('GET', uri)
        ..headers.addAll(headers)
        ..followRedirects = false;
      final response =
          await transport.send(request).timeout(const Duration(seconds: 15));
      if (response.statusCode != 200 ||
          (response.contentLength ?? 0) > maxBytes)
        throw StateError('Media unavailable or too large');
      sink = file.openWrite();
      var bytes = 0;
      chunks = StreamIterator(response.stream);
      while (true) {
        final remaining = const Duration(seconds: 90) - elapsed.elapsed;
        if (remaining <= Duration.zero)
          throw TimeoutException('Download took too long');
        if (!await chunks.moveNext().timeout(
            remaining < const Duration(seconds: 30)
                ? remaining
                : const Duration(seconds: 30))) break;
        final chunk = chunks.current;
        bytes += chunk.length;
        if (bytes > maxBytes) throw StateError('Media too large');
        sink.add(chunk);
        await sink.flush();
      }
      if (bytes == 0) throw StateError('Media is empty');
      await sink.close();
      sink = null;
      complete = true;
      return file;
    } finally {
      await chunks?.cancel();
      try {
        await sink?.close();
      } finally {
        if (client == null) transport.close();
        if (!complete && await file.exists()) await file.delete();
      }
    }
  }
}
