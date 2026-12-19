import 'package:flutter/material.dart';
import 'dart:async';
import 'package:cached_network_image/cached_network_image.dart';
import 'package:ketua_ui/service/extention/string_extention.dart';
import 'package:ketua_ui/common/feed_tabs.dart';
import 'package:ketua_ui/screen/short_video_screen/short_video_screen.dart';
import 'package:get/get.dart';
import 'package:ketua_ui/screen/preference_screen/preference_screen.dart';
import 'package:ketua_ui/utils/color_res.dart';
import 'package:ketua_ui/screen/explore_screen/explore_screen_view_model.dart';
import 'package:ketua_ui/screen/explore_screen/widgets/bottom_bottons.dart';
import 'package:ketua_ui/screen/explore_screen/widgets/full_image_view.dart';
import 'package:stacked/stacked.dart';

class ExploreScreen extends StatefulWidget {
  const ExploreScreen({super.key});
  @override
  State<ExploreScreen> createState() => _ExploreScreenState();
}

class _ExploreScreenState extends State<ExploreScreen> {
  int feed = 0;
  final Set<String> _warmImages = {};
  List<String> _wantedImages = [];
  bool _warming = false, _scheduled = false;

  void warmProfiles(ExploreScreenViewModel model) {
    final profiles =
        model.combinedList.skip(model.currentCombinedIndex).take(6);
    final urls = <String>[
      for (final user in profiles)
        for (final image
            in (user.images ?? []).take(user == profiles.firstOrNull ? 3 : 1))
          if (image.image?.isNotEmpty == true) image.image!.addBaseURL(),
    ];
    _wantedImages = feed == 0 ? urls.toSet().toList() : [];
    _warmImages.removeWhere((url) => !_wantedImages.contains(url));
    if (_warming || _scheduled || _wantedImages.isEmpty) return;
    _scheduled = true;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      _scheduled = false;
      if (mounted) unawaited(_warmNext());
    });
  }

  Future<void> _warmNext() async {
    if (_warming || !mounted) return;
    _warming = true;
    final width = (MediaQuery.sizeOf(context).width *
            MediaQuery.devicePixelRatioOf(context))
        .round()
        .clamp(1, 1600);
    try {
      while (mounted) {
        final pending =
            _wantedImages.where((url) => !_warmImages.contains(url));
        if (pending.isEmpty) break;
        final url = pending.first;
        _warmImages.add(url);
        await precacheImage(
            ResizeImage.resizeIfNeeded(
                width, null, CachedNetworkImageProvider(url)),
            context,
            onError: (_, __) {});
      }
    } finally {
      _warming = false;
    }
  }

  bool videosVisited = false;
  void selectFeed(int next) => setState(() {
        feed = next;
        videosVisited = videosVisited || next == 1;
      });

  @override
  Widget build(BuildContext context) {
    return ViewModelBuilder<ExploreScreenViewModel>.reactive(
      onViewModelReady: (model) {
        model.init();
      },
      viewModelBuilder: () => ExploreScreenViewModel(),
      builder: (context, model, child) {
        warmProfiles(model);
        final profiles = Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: 20,
          children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(20, 4, 20, 0),
              child: Row(children: [
                Expanded(child: FeedTabs(selected: feed, onSelect: selectFeed)),
                IconButton(
                    tooltip: 'Discovery preferences',
                    icon: const Icon(Icons.tune_rounded),
                    onPressed: () async {
                      final saved =
                          await Get.to(() => const PreferenceScreen());
                      if (saved == true) model.resetDiscovery();
                    }),
                if (model.failedSwipeCount > 0)
                  IconButton(
                      tooltip: 'Retry unsaved swipes',
                      onPressed: model.retryFailedSwipes,
                      icon: const Icon(Icons.sync_rounded)),
                IconButton(
                    tooltip: 'Boost',
                    onPressed: model.onBoostTap,
                    icon: const Icon(Icons.bolt_rounded,
                        color: ColorRes.ketuaAccent)),
              ]),
            ),
            if (model.failedSwipeCount > 0 ||
                model.actionPending ||
                model.pendingSwipeCount > 0)
              Padding(
                  padding: const EdgeInsets.symmetric(horizontal: 24),
                  child: Text(
                      model.failedSwipeCount > 0
                          ? '${model.failedSwipeCount} swipe(s) were not saved.'
                          : model.actionPending
                              ? 'Confirming action…'
                              : 'Saving ${model.pendingSwipeCount} swipe(s)…',
                      style: const TextStyle(
                          color: ColorRes.textSecondaryDark, fontSize: 12))),
            FullImageView(model: model),
            if (model.combinedList.isNotEmpty && !model.deckExhausted)
              BottomButtons(model: model),
          ],
        );
        return IndexedStack(index: feed, children: [
          TickerMode(enabled: feed == 0, child: profiles),
          if (videosVisited)
            TickerMode(
                enabled: feed == 1,
                child: ShortVideoScreen(
                    embeddedHeader:
                        FeedTabs(selected: feed, onSelect: selectFeed)))
          else
            const SizedBox(),
        ]);
      },
    );
  }
}
