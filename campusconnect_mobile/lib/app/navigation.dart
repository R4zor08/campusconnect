import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

/// Root navigator key shared by GoRouter and the Dio auth interceptors.
final GlobalKey<NavigatorState> navigatorKey = GlobalKey<NavigatorState>();

/// Clears the navigation stack and shows the login screen (used on 401).
void redirectToLogin() {
  final context = navigatorKey.currentContext;
  if (context != null) GoRouter.of(context).go('/login');
}
