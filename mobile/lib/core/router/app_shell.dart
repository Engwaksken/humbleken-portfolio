import 'package:material_ui/material_ui.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../features/auth/data/auth_repository.dart';
import '../../features/site/data/site_repository.dart';
import '../../features/staff/data/staff_repository.dart';

/// Bottom navigation around the shell branches.
///
/// Customers and visitors browse the site; Explore and Chat are hidden when the
/// site has nothing for them. The Work and Articles lists, opened from the menu,
/// count as part of Explore. Staff get the tabs for their role instead, and
/// reach the site itself from the menu.
class AppShell extends ConsumerWidget {
  const AppShell({super.key, required this.shell});

  final StatefulNavigationShell shell;

  static const _explore = 10;

  static const _destinations = [
    (branch: 0, icon: Icons.home_outlined, selected: Icons.home, label: 'Home'),
    (branch: 1, icon: Icons.design_services_outlined, selected: Icons.design_services, label: 'Services'),
    (branch: _explore, icon: Icons.explore_outlined, selected: Icons.explore, label: 'Explore'),
    (branch: 5, icon: Icons.forum_outlined, selected: Icons.forum, label: 'Chat'),
    (branch: 4, icon: Icons.person_outline, selected: Icons.person, label: 'Account'),
  ];

  static const _overview = (branch: 6, icon: Icons.dashboard_outlined, selected: Icons.dashboard, label: 'Overview');
  static const _requests = (branch: 7, icon: Icons.inbox_outlined, selected: Icons.inbox, label: 'Requests');
  static const _tickets = (branch: 8, icon: Icons.forum_outlined, selected: Icons.forum, label: 'Tickets');
  static const _content = (branch: 9, icon: Icons.edit_note_outlined, selected: Icons.edit_note, label: 'Content');

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final user = ref.watch(authControllerProvider).value;
    final isStaff = user?.isStaff ?? false;
    final waiting = isStaff ? ref.watch(staffOverviewProvider).value?.requests : null;
    final badges = {7: waiting?.newRequests ?? 0, 8: waiting?.openTickets ?? 0};

    final features = ref.watch(siteConfigProvider.select((s) => s.features));
    final siteTabs = _destinations
        .where(
          (d) =>
              (d.branch != _explore || features.projects || features.articles) && (d.branch != 5 || features.chatbot),
        )
        .toList();
    final visible = isStaff
        ? [
            _overview,
            if (user!.canManageRequests) ...[_requests, _tickets],
            if (user.canManageContent) _content,
            _destinations.last,
          ]
        : siteTabs;

    final current = !isStaff && const [2, 3].contains(shell.currentIndex) ? _explore : shell.currentIndex;
    final selectedIndex = visible.indexWhere((d) => d.branch == current);

    // Staff looking at the site from the menu are on none of their tabs.
    final onTab = selectedIndex >= 0;

    return Scaffold(
      body: shell,
      bottomNavigationBar: NavigationBar(
        selectedIndex: onTab ? selectedIndex : 0,
        indicatorColor: onTab ? null : Colors.transparent,
        onDestinationSelected: (index) {
          final branch = visible[index].branch;
          // Re-selecting the current tab returns it to its root.
          shell.goBranch(branch, initialLocation: branch == shell.currentIndex);
        },
        destinations: [
          for (final d in visible)
            NavigationDestination(
              icon: _icon(d.icon, badges[d.branch] ?? 0),
              selectedIcon: _icon(onTab ? d.selected : d.icon, badges[d.branch] ?? 0),
              label: d.label,
            ),
        ],
      ),
    );
  }

  Widget _icon(IconData icon, int count) => count == 0
      ? Icon(icon)
      : Badge(
          label: Text(count > 99 ? '99+' : '$count', semanticsLabel: '$count waiting'),
          child: Icon(icon),
        );
}
