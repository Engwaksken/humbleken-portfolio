import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../../core/router/routes.dart';
import '../../../core/utils/format.dart';
import '../../../core/widgets/brand.dart';
import '../../../core/widgets/layout.dart';
import '../../../core/widgets/state_views.dart';
import '../../../core/widgets/tappable_card.dart';
import '../../auth/data/auth_repository.dart';
import '../data/staff_models.dart';
import '../data/staff_repository.dart';
import 'staff_widgets.dart';

/// Where staff start: what is waiting for them, for the areas their role covers.
class StaffDashboardScreen extends ConsumerWidget {
  const StaffDashboardScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final user = ref.watch(authControllerProvider).value;
    final overview = ref.watch(staffOverviewProvider);

    Future<void> refresh() async {
      ref.invalidate(staffOverviewProvider);
      try {
        await ref.read(staffOverviewProvider.future);
      } catch (_) {}
    }

    return TopLevelScaffold(
      onBrand: true,
      body: BrandedPageBody(
        onRefresh: refresh,
        header: GradientHeader(
          eyebrow: user?.roleLabel,
          title: user == null ? 'Overview' : 'Hello, ${user.name.split(' ').first}',
          intro: _summary(overview.value),
        ),
        children: switch (overview) {
          AsyncValue(:final value?) => _content(context, value),
          AsyncValue(:final error?) => [ErrorView(error: error, onRetry: refresh)],
          _ => const [LoadingView(label: 'Loading overview')],
        },
      ),
    );
  }

  static String? _summary(StaffOverview? overview) {
    final requests = overview?.requests;
    if (requests == null) return null;
    final waiting = requests.newRequests + requests.openTickets;
    return switch (waiting) {
      0 => 'Nothing is waiting for a reply.',
      1 => '1 item is waiting for a reply.',
      _ => '$waiting items are waiting for a reply.',
    };
  }

  List<Widget> _content(BuildContext context, StaffOverview overview) {
    final requests = overview.requests;
    final content = overview.content;
    return [
      if (requests != null) ...[
        const SectionHeading(title: 'Waiting for you'),
        const SizedBox(height: 14),
        ResponsiveGrid(
          children: [
            _CountTile(
              icon: Icons.mail_outline,
              count: requests.newEnquiries,
              label: 'New enquiries',
              route: '${Routes.staffEnquiries}?status=new',
            ),
            _CountTile(
              icon: Icons.event_outlined,
              count: requests.newBookings,
              label: 'New appointment requests',
              route: '${Routes.staffBookings}?status=new',
            ),
            _CountTile(
              icon: Icons.forum_outlined,
              count: requests.openTickets,
              label: 'Open tickets',
              route: '${Routes.staffTickets}?status=open',
            ),
          ],
        ),
        const SizedBox(height: 28),
        const SectionHeading(title: 'Next appointments'),
        const SizedBox(height: 14),
        if (requests.upcoming.isEmpty)
          const Text('No confirmed appointments are coming up.')
        else
          for (final booking in requests.upcoming) ...[
            StaffListTile(
              title: booking.name,
              subtitle: [formatDateTime(booking.preferredAt), ?booking.service].join(', '),
              status: booking.status,
              statusLabel: booking.statusLabel,
              route: '${Routes.staffBookings}/${booking.id}',
            ),
            const SizedBox(height: 10),
          ],
        const SizedBox(height: 18),
      ],
      if (content != null) ...[
        const SectionHeading(title: 'Content'),
        const SizedBox(height: 14),
        ResponsiveGrid(
          children: [
            _CountTile(
              icon: Icons.article_outlined,
              count: content.draftArticles,
              label: 'Draft articles (${content.publishedArticles} published)',
              route: '${Routes.staffArticles}?status=draft',
            ),
            _CountTile(
              icon: Icons.work_outline,
              count: content.draftProjects,
              label: 'Draft projects (${content.publishedProjects} published)',
              route: '${Routes.staffProjects}?status=draft',
            ),
          ],
        ),
      ],
    ];
  }
}

class _CountTile extends StatelessWidget {
  const _CountTile({required this.icon, required this.count, required this.label, required this.route});

  final IconData icon;
  final int count;
  final String label;
  final String route;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return TappableCard(
      onTap: () => context.go(route),
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Row(
          children: [
            IconBadge(icon: icon, size: 44),
            const SizedBox(width: 14),
            Expanded(child: Text(label, style: theme.textTheme.titleMedium)),
            const SizedBox(width: 8),
            Text(
              '$count',
              style: theme.textTheme.headlineSmall?.copyWith(
                color: count == 0 ? theme.colorScheme.onSurfaceVariant : theme.colorScheme.primary,
              ),
            ),
          ],
        ),
      ),
    );
  }
}
