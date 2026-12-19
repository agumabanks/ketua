import 'package:flutter/material.dart';
import 'package:ketua_ui/common/common_ui.dart';
import 'package:ketua_ui/screen/search_screen/search_screen_view_model.dart';
import 'package:ketua_ui/screen/search_screen/widgets/search_bar_area.dart';
import 'package:ketua_ui/screen/search_screen/widgets/user_list.dart';
import 'package:ketua_ui/utils/color_res.dart';
import 'package:stacked/stacked.dart';

class SearchScreen extends StatelessWidget {
  const SearchScreen({super.key});

  @override
  Widget build(BuildContext context) {
    return ViewModelBuilder<SearchScreenViewModel>.reactive(
      onViewModelReady: (model) {
        model.init();
      },
      viewModelBuilder: () => SearchScreenViewModel(),
      builder: (context, model, child) {
        return Scaffold(
          backgroundColor: ColorRes.white,
          body: Column(
            children: [
              SearchBarArea(
                searchController: model.searchController,
                selectedTab: model.selectedTab,
                tabList: model.tabList,
                onBackBtnTap: model.onBackBtnTap,
                onSearchBtnTap: model.onSearchingUser,
                onLocationTap: model.onLocationTap,
                onTabSelect: model.onTabSelect,
                viewModel: model,
              ),
              const SizedBox(height: 11),
              if (model.searchError != null)
                TextButton(
                    onPressed: model.retry,
                    child: Text('${model.searchError} Retry')),
              if (!model.isLoading &&
                  model.searchError == null &&
                  model.searchUsers.isEmpty)
                Expanded(
                    child: Center(
                        child: Padding(
                  padding: const EdgeInsets.all(24),
                  child: Column(mainAxisSize: MainAxisSize.min, children: [
                    const Icon(Icons.search_off_rounded, size: 44),
                    const SizedBox(height: 12),
                    const Text('No people found',
                        style: TextStyle(
                            fontSize: 20, fontWeight: FontWeight.w600)),
                    const SizedBox(height: 8),
                    const Text('Try another name or clear your search.',
                        textAlign: TextAlign.center),
                    if (model.searchController.text.isNotEmpty)
                      TextButton(
                          onPressed: model.clearSearch,
                          child: const Text('Clear search')),
                  ]),
                ))),
              if (model.isLoading ||
                  model.searchError != null ||
                  model.searchUsers.isNotEmpty)
                model.isLoading && model.searchUsers.isEmpty
                    ? Expanded(child: CommonUI.lottieWidget())
                    : UserList(
                        controller: model.scrollController,
                        userList: model.searchUsers,
                        onUserTap: model.onUserTap,
                      ),
              const SizedBox(height: 10),
            ],
          ),
        );
      },
    );
  }
}
