import 'dart:convert';

import 'package:app_links/app_links.dart';
import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:ketua_ui/service/logger.dart';
import 'package:ketua_ui/utils/const_res.dart';
import 'package:share_plus/share_plus.dart';

enum ShareKeys {
  post('post'),
  user("user");

  const ShareKeys(this.value);

  final String value;
}

class ShareManager {
  static var shared = ShareManager();
  var isListenerConfigured = false;

  void listen(Function(ShareKeys key, int value) completion,
      {void Function(String roomId)? onLive}) {
    if (isListenerConfigured) return;
    isListenerConfigured = true;
    Uri? last;
    DateTime? lastAt;
    void open(Uri uri) {
      final now = DateTime.now();
      if (last == uri &&
          lastAt != null &&
          now.difference(lastAt!) < const Duration(seconds: 2)) return;
      last = uri;
      lastAt = now;
      final room = liveRoomFromUri(uri);
      if (room != null) {
        onLive?.call(room);
        return;
      }
      Loggers.info('Share Link Opened: $uri ${uri.pathSegments} ${uri.path}');
      if (uri.host != Uri.parse(ConstRes.base).host ||
          uri.pathSegments.length != 2 ||
          uri.pathSegments.first != "s") return;
      try {
        if (uri.pathSegments.isNotEmpty) {
          var encoded = uri.pathSegments.last;
          Loggers.success(encoded);
          var decoded = safeBase64Decode(encoded);

          var values = decoded.split('_');
          var shareKey = ShareKeys.values.firstWhere(
            (element) => element.value == values.first,
            orElse: () => throw FormatException('Invalid share type'),
          );
          completion(shareKey, int.parse(values.last));
        }
      } on FormatException {/* Ignore malformed external links. */}
    }

    AppLinks().getInitialLink().then((uri) {
      if (uri != null) open(uri);
    }).catchError((_) {});
    AppLinks().uriLinkStream.listen(open);
  }

  static String? liveRoomFromUri(Uri uri) {
    if (uri.scheme != 'https' ||
        uri.host != Uri.parse(ConstRes.base).host ||
        uri.userInfo.isNotEmpty ||
        uri.hasPort && uri.port != 443 ||
        uri.pathSegments.length != 2 ||
        uri.pathSegments.first != 'live') return null;
    final id = uri.pathSegments.last;
    return RegExp(
                r'^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$')
            .hasMatch(id)
        ? id
        : null;
  }

  void getValuesFromURL(
      {required String url,
      required Function(String key, int value) completion}) {
    var uri = Uri.parse(url);
    if (uri.pathSegments.isNotEmpty) {
      var encoded = uri.pathSegments.last;
      Loggers.success(encoded);
      var decoded = safeBase64Decode(encoded);

      var values = decoded.split('_');
      completion(values.first, int.parse(values.last));
    }
  }

  void shareTheContent({required ShareKeys key, required int value}) {
    final encoded = safeBase64Encode('${key.value}_$value');
    final url = '${ConstRes.base}s/$encoded';
    final context = Get.context!;

    final box = context.findRenderObject() as RenderBox?;
    final origin = box!.localToGlobal(Offset.zero) & box.size;

    // Share.share("$url", sharePositionOrigin: box!.localToGlobal(Offset.zero) & box.size);
    SharePlus.instance
        .share(ShareParams(uri: Uri.parse(url), sharePositionOrigin: origin));
  }

  String getLink({required ShareKeys key, required int value}) {
    final encoded = safeBase64Encode('${key.value}_$value');
    final url = '${ConstRes.base}s/$encoded';
    return url;
  }

  String safeBase64Encode(String input) {
    // Encode normally
    String encoded = base64.encode(utf8.encode(input));

    // Remove all '=' padding at the end
    return encoded.replaceAll('=', '');
  }

  String safeBase64Decode(String input) {
    // Remove all whitespace
    input = input.trim();

    // Remove any invalid padding (> 2 '=' at end)
    input = input.replaceAll(RegExp(r'=+$'), '');

    // Add correct padding (base64 should be multiple of 4)
    while (input.length % 4 != 0) {
      input += '=';
    }

    // Validate decoded format: must be "type_id" where type is 'post' or 'user' and id is numeric
    final decoded = utf8.decode(base64.decode(input));
    final parts = decoded.split('_');
    if (parts.length != 2 ||
        (parts[0] != 'post' && parts[0] != 'user') ||
        int.tryParse(parts[1]) == null) {
      throw FormatException('Invalid share link format');
    }

    return decoded;
  }
}
