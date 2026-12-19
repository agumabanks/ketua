import 'package:flutter/widgets.dart';

class PrivacyNavigation extends NavigatorObserver {
  static final instance = PrivacyNavigation();
  final List<Route<dynamic>> routes = [];
  bool exposes(Route<dynamic>? route) {
    if (route == null) return false;
    if (routes.isEmpty) return route.isCurrent;
    for (final top in routes.reversed) {
      if (top == route) return true;
      if (top is PageRoute && top.opaque) return false;
    }
    return false;
  }

  @override
  void didPush(Route<dynamic> route, Route<dynamic>? previousRoute) {
    routes.add(route);
  }

  @override
  void didPop(Route<dynamic> route, Route<dynamic>? previousRoute) {
    routes.remove(route);
  }

  @override
  void didRemove(Route<dynamic> route, Route<dynamic>? previousRoute) {
    routes.remove(route);
  }

  @override
  void didReplace({Route<dynamic>? newRoute, Route<dynamic>? oldRoute}) {
    final index = oldRoute == null ? -1 : routes.indexOf(oldRoute);
    if (index >= 0) {
      if (newRoute == null) {
        routes.removeAt(index);
      } else {
        routes[index] = newRoute;
      }
    } else if (newRoute != null) {
      routes.add(newRoute);
    }
  }
}
