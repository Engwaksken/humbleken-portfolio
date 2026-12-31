import 'package:material_ui/material_ui.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../features/articles/presentation/article_detail_screen.dart';
import '../../features/articles/presentation/articles_screen.dart';
import '../../features/auth/data/auth_repository.dart';
import '../../features/auth/presentation/account_screen.dart';
import '../../features/auth/presentation/forgot_password_screen.dart';
import '../../features/auth/presentation/register_screen.dart';
import '../../features/booking/presentation/booking_screen.dart';
import '../../features/chatbot/presentation/chat_screen.dart';
import '../../features/contact/presentation/contact_screen.dart';
import '../../features/feed/data/feed_models.dart';
import '../../features/feed/presentation/explore_screen.dart';
import '../../features/home/presentation/home_screen.dart';
import '../../features/legal/privacy_policy_screen.dart';
import '../../features/pages/presentation/generic_page_screen.dart';
import '../../features/projects/presentation/project_detail_screen.dart';
import '../../features/projects/presentation/projects_screen.dart';
import '../../features/services/presentation/service_detail_screen.dart';
import '../../features/services/presentation/services_screen.dart';
import '../../features/staff/data/staff_models.dart';
import '../../features/staff/presentation/staff_booking_screen.dart';
import '../../features/staff/presentation/staff_content_screens.dart';
import '../../features/staff/presentation/staff_dashboard_screen.dart';
import '../../features/staff/presentation/staff_enquiry_screen.dart';
import '../../features/staff/presentation/staff_requests_screen.dart';
import '../../features/staff/presentation/staff_ticket_screens.dart';
import '../../features/tickets/presentation/new_ticket_screen.dart';
import '../../features/tickets/presentation/ticket_detail_screen.dart';
import 'app_shell.dart';
import 'routes.dart';

final rootNavigatorKey = GlobalKey<NavigatorState>(debugLabel: 'root');

/// Keeps people out of screens their role cannot use. The server checks the
/// role as well; this only avoids showing screens that would fail.
///
/// [auth] without a value means the role is not known yet (starting up, or
/// offline), so nothing is refused.
String? roleRedirect(String path, AsyncValue<AppUser?> auth) {
  if (path == '/') return Routes.home;
  if (path != Routes.staff && !path.startsWith('${Routes.staff}/')) return null;
  if (!auth.hasValue) return null;

  final user = auth.value;
  if (user == null) return Routes.account;
  if (!user.isStaff) return Routes.home;

  bool within(List<String> roots) => roots.any((root) => path == root || path.startsWith('$root/'));
  final allowed =
      path == Routes.staff ||
      (user.canManageRequests && within([Routes.staffEnquiries, Routes.staffBookings, Routes.staffTickets])) ||
      (user.canManageContent && within([Routes.staffArticles, Routes.staffProjects]));
  return allowed ? null : Routes.staff;
}

int _id(GoRouterState state) => int.tryParse(state.pathParameters['id']!) ?? 0;

/// A list with a detail screen under it. The list has no page transition, so
/// switching between two lists on the same tab feels like changing a filter.
GoRoute _staffList(String path, Widget Function(String? status) list, Widget Function(int id) detail) => GoRoute(
  path: path,
  pageBuilder: (_, state) => NoTransitionPage(key: state.pageKey, child: list(state.uri.queryParameters['status'])),
  routes: [GoRoute(path: ':id', parentNavigatorKey: rootNavigatorKey, builder: (_, state) => detail(_id(state)))],
);

final routerProvider = Provider<GoRouter>((ref) {
  final roleChanged = ValueNotifier(0);
  ref.onDispose(roleChanged.dispose);

  final router = GoRouter(
    navigatorKey: rootNavigatorKey,
    initialLocation: Routes.home,
    refreshListenable: roleChanged,
    redirect: (context, state) => roleRedirect(state.uri.path, ref.read(authControllerProvider)),
    routes: [
      StatefulShellRoute.indexedStack(
        builder: (context, state, shell) => AppShell(shell: shell),
        branches: [
          StatefulShellBranch(
            routes: [GoRoute(path: Routes.home, builder: (_, _) => const HomeScreen())],
          ),
          StatefulShellBranch(
            routes: [
              GoRoute(
                path: Routes.services,
                builder: (_, _) => const ServicesScreen(),
                routes: [
                  GoRoute(
                    path: ':slug',
                    parentNavigatorKey: rootNavigatorKey,
                    builder: (_, state) => ServiceDetailScreen(slug: state.pathParameters['slug']!),
                  ),
                ],
              ),
            ],
          ),
          StatefulShellBranch(
            routes: [
              GoRoute(
                path: Routes.work,
                builder: (_, _) => const ProjectsScreen(),
                routes: [
                  GoRoute(
                    path: ':slug',
                    parentNavigatorKey: rootNavigatorKey,
                    builder: (_, state) => ProjectDetailScreen(slug: state.pathParameters['slug']!),
                  ),
                ],
              ),
            ],
          ),
          StatefulShellBranch(
            routes: [
              GoRoute(
                path: Routes.articles,
                builder: (_, _) => const ArticlesScreen(),
                routes: [
                  GoRoute(
                    path: ':slug',
                    parentNavigatorKey: rootNavigatorKey,
                    builder: (_, state) => ArticleDetailScreen(slug: state.pathParameters['slug']!),
                  ),
                ],
              ),
            ],
          ),
          StatefulShellBranch(
            routes: [
              GoRoute(
                path: Routes.account,
                builder: (_, _) => const AccountScreen(),
                routes: [
                  GoRoute(
                    path: 'register',
                    parentNavigatorKey: rootNavigatorKey,
                    builder: (_, _) => const RegisterScreen(),
                  ),
                  GoRoute(
                    path: 'forgot-password',
                    parentNavigatorKey: rootNavigatorKey,
                    builder: (_, _) => const ForgotPasswordScreen(),
                  ),
                  GoRoute(
                    path: 'tickets/new',
                    parentNavigatorKey: rootNavigatorKey,
                    builder: (_, _) => const NewTicketScreen(),
                  ),
                  GoRoute(
                    path: 'tickets/:id',
                    parentNavigatorKey: rootNavigatorKey,
                    builder: (_, state) => TicketDetailScreen(id: int.tryParse(state.pathParameters['id']!) ?? 0),
                  ),
                ],
              ),
            ],
          ),
          StatefulShellBranch(
            routes: [GoRoute(path: Routes.assistant, builder: (_, _) => const ChatScreen())],
          ),
          // Staff tabs: see AppShell for who gets which.
          StatefulShellBranch(
            routes: [GoRoute(path: Routes.staff, builder: (_, _) => const StaffDashboardScreen())],
          ),
          StatefulShellBranch(
            routes: [
              _staffList(
                Routes.staffEnquiries,
                (status) => StaffEnquiriesScreen(status: status),
                (id) => StaffEnquiryScreen(id: id),
              ),
              _staffList(
                Routes.staffBookings,
                (status) => StaffBookingsScreen(status: status),
                (id) => StaffBookingScreen(id: id),
              ),
            ],
          ),
          StatefulShellBranch(
            routes: [
              _staffList(
                Routes.staffTickets,
                (status) => StaffTicketsScreen(status: status),
                (id) => StaffTicketScreen(id: id),
              ),
            ],
          ),
          StatefulShellBranch(
            routes: [
              for (final type in ContentType.values)
                _staffList(
                  type.route,
                  (status) => StaffContentListScreen(type: type, status: status),
                  (id) => StaffContentScreen(type: type, id: id),
                ),
            ],
          ),
          StatefulShellBranch(
            routes: [
              GoRoute(
                path: Routes.explore,
                pageBuilder: (_, state) => NoTransitionPage(
                  key: state.pageKey,
                  child: ExploreScreen(filter: FeedFilter.parse(state.uri.queryParameters['show'])),
                ),
              ),
            ],
          ),
        ],
      ),
      GoRoute(
        path: Routes.approach,
        builder: (_, _) => const GenericPageScreen(pageKey: 'approach', fallbackTitle: 'My approach'),
      ),
      GoRoute(
        path: Routes.booking,
        builder: (_, state) =>
            BookingScreen(initialServiceId: int.tryParse(state.uri.queryParameters['service'] ?? '')),
      ),
      GoRoute(path: Routes.contact, builder: (_, _) => const ContactScreen()),
      GoRoute(path: Routes.privacy, builder: (_, _) => const PrivacyPolicyScreen()),
    ],
  );
  ref.onDispose(router.dispose);

  ref.listen(authControllerProvider, (previous, next) {
    roleChanged.value++;

    // Staff start on their dashboard, at launch and after signing in, unless
    // they are already somewhere else, such as a tapped notification.
    final user = next.value;
    if (user == null || !user.isStaff || previous?.value?.id == user.id) return;
    final path = router.routeInformationProvider.value.uri.path;
    if (path == Routes.home || path == Routes.account) router.go(Routes.staff);
  });

  return router;
});
