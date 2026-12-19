import 'dart:async';

import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:ketua_ui/api_provider/api_provider.dart';
import 'package:ketua_ui/model/setting_model.dart';
import 'package:ketua_ui/model/user/registration_user.dart';
import 'package:ketua_ui/screen/map_screen/map_screen.dart';
import 'package:ketua_ui/screen/randoms_screen/randoms_screen.dart';
import 'package:ketua_ui/screen/user_detail_screen/user_detail_screen.dart';
import 'package:ketua_ui/service/session_manager.dart';
import 'package:stacked/stacked.dart';

class SearchScreenViewModel extends BaseViewModel {
  String selectedTab = '';
  int selectedTabId = 0;
  TextEditingController searchController = TextEditingController();
  List<Interests> tabList = [];
  List<UserData> searchUsers = [];
  bool isLoading = false;
  ScrollController scrollController = ScrollController();
  UserData? myUserData = SessionManager.instance.getUser();

  Appdata? settingAppData;
  Timer? _timer;

  RxList<UserData> filterUsers = <UserData>[].obs;
  RxInt currentFilterUserIndex = 0.obs;

  void init() {
    getInterestApiCall();
    getSearchByUser();
    fetchScrollData();
  }

  void getInterestApiCall() {
    SettingData? settingData = SessionManager.instance.getSettings();
    settingAppData = settingData?.appdata;
    tabList = settingData?.interests ?? [];
    notifyListeners();
  }

  void fetchScrollData() {
    scrollController.addListener(
      () {
        if (scrollController.offset >=
                scrollController.position.maxScrollExtent &&
            !isLoading &&
            hasMore &&
            searchError == null) {
          if (selectedTab.isEmpty) {
            getSearchByUser();
          } else {
            getSearchById(selectedTabId);
          }
        }
      },
    );
  }

  bool _closed = false;
  int _generation = 0;
  String? searchError;
  bool hasMore = true;
  void getSearchByUser() => _search();
  void getSearchById(int interestId) => _search(interestId: interestId);
  void retry() =>
      selectedTab.isEmpty ? getSearchByUser() : getSearchById(selectedTabId);
  void _search({int? interestId}) {
    final generation = ++_generation;
    final query = searchController.text;
    final offset = searchUsers.length;
    final owner = SessionManager.instance.getUserID();
    isLoading = true;
    searchError = null;
    notifyListeners();
    _timer?.cancel();
    _timer = Timer(const Duration(milliseconds: 300), () async {
      try {
        List<UserData> rows;
        if (interestId == null) {
          final response = await ApiProvider()
              .searchUser(searchKeyword: query, start: offset)
              .timeout(const Duration(seconds: 15));
          if (response.status != true)
            throw StateError(response.message ?? 'Search unavailable');
          rows = response.data ?? [];
        } else {
          final response = await ApiProvider()
              .searchUserById(
                  searchKeyword: query, interestId: interestId, start: offset)
              .timeout(const Duration(seconds: 15));
          if (response.status != true)
            throw StateError(response.message ?? 'Search unavailable');
          rows = response.data ?? [];
        }
        if (_closed ||
            generation != _generation ||
            owner != SessionManager.instance.getUserID()) return;
        final known = searchUsers.map((u) => u.id).toSet();
        searchUsers.addAll(rows.where((u) => known.add(u.id)));
        hasMore = rows.isNotEmpty;
      } catch (_) {
        if (!_closed && generation == _generation)
          searchError = 'Search could not load. Your query is kept.';
      } finally {
        if (!_closed && generation == _generation) {
          isLoading = false;
          notifyListeners();
        }
      }
    });
  }

  void onBackBtnTap() {
    if (selectedTab == '') {
      Get.back();
    } else {
      selectedTab = '';
      searchUsers = [];
      hasMore = true;
      getSearchByUser();
      notifyListeners();
    }
  }

  void clearSearch() {
    searchController.clear();
    onSearchingUser('');
  }

  void onSearchingUser(String value) {
    searchUsers = [];
    hasMore = true;
    if (searchController.text.isEmpty) {
      searchController.clear();
    }
    if (selectedTab.isNotEmpty) {
      getSearchById(selectedTabId);
    } else {
      getSearchByUser();
    }
  }

  void onLocationTap() {
    Get.to(() => const MapScreen());
  }

  void onTabSelect(Interests value) {
    selectedTab = value.title ?? '';
    selectedTabId = value.id ?? -1;
    searchUsers = [];
    hasMore = true;
    getSearchById(selectedTabId);
    notifyListeners();
  }

  void onUserTap(UserData? data) {
    Get.to(() => UserDetailScreen(userData: data));
  }

  @override
  void dispose() {
    _closed = true;
    _generation++;
    searchController.dispose();
    scrollController.dispose();
    _timer?.cancel();
    super.dispose();
  }

  void onFilterTap() {
    Get.to(() => const RandomsScreen());
    // Get.bottomSheet(FilterSheet(model: this), isScrollControlled: true);
  }
}
