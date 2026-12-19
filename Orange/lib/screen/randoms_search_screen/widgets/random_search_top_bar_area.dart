import 'package:ketua_ui/common/button/app_back_button.dart';
import 'package:flutter/material.dart';
import 'package:ketua_ui/generated/l10n.dart';
import 'package:ketua_ui/utils/asset_res.dart';
import 'package:ketua_ui/utils/color_res.dart';

class RandomSearchTopBarArea extends StatelessWidget {
  final VoidCallback onBackBtnTap;

  const RandomSearchTopBarArea({
    super.key,
    required this.onBackBtnTap,
  });

  @override
  Widget build(BuildContext context) {
    return SafeArea(
      bottom: false,
      child: Padding(
        padding: const EdgeInsets.fromLTRB(20, 20, 20, 0),
        child: Stack(
          alignment: Alignment.centerLeft,
          children: [
            AppBackButton(onPressed: onBackBtnTap, color: ColorRes.themeColor),
            Row(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                Image.asset(
                  AssetRes.themeLabel,
                  height: 28,
                  width: 94,
                ),
                const SizedBox(width: 4),
                Text(
                  S.current.randoms,
                  style: const TextStyle(
                    color: ColorRes.black,
                    fontSize: 21,
                  ),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}
