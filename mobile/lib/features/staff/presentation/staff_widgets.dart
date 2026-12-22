import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../../core/api/api_exception.dart';
import '../../../core/api/paginated_notifier.dart';
import '../../../core/router/routes.dart';
import '../../../core/utils/links.dart';
import '../../../core/widgets/brand.dart';
import '../../../core/widgets/layout.dart';
import '../../../core/widgets/paginated_list_view.dart';
import '../../../core/widgets/state_views.dart';
import '../../../core/widgets/tappable_card.dart';
import '../data/staff_models.dart';
import '../data/staff_repository.dart';

/// Status label coloured by what it means for staff: needs attention, under
/// way, done well, or finished.
class StaffStatusPill extends StatelessWidget {
  const StaffStatusPill({super.key, required this.status, required this.label});

  final String status;
  final String label;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final (bg, fg) = switch (status) {
      'new' || 'open' || 'draft' => (scheme.primaryContainer, scheme.onPrimaryContainer),
      'in_progress' || 'contacted' => (scheme.secondaryContainer, scheme.onSecondaryContainer),
      'confirmed' || 'answered' || 'published' => (scheme.tertiaryContainer, scheme.onTertiaryContainer),
      'declined' => (scheme.errorContainer, scheme.onErrorContainer),
      _ => (scheme.surfaceContainerHighest, scheme.onSurfaceVariant),
    };
    return Semantics(
      label: 'Status: $label',
      excludeSemantics: true,
      child: InfoPill(label: label, background: bg, foreground: fg),
    );
  }
}

/// A tab's list: an optional switch between two lists, status filters, and the
/// items. The filter lives in the route, so dashboard tiles can link to it.
class StaffListScaffold<T> extends StatelessWidget {
  const StaffListScaffold({
    super.key,
    required this.title,
    required this.route,
    required this.status,
    required this.statuses,
    required this.value,
    required this.notifier,
    required this.onRefresh,
    required this.itemBuilder,
    required this.emptyMessage,
    this.siblings = const [],
  });

  final String title;
  final String route;
  final String? status;
  final List<StatusOption> statuses;
  final AsyncValue<PaginatedState<T>> value;
  final PaginatedNotifier<T> notifier;
  final Future<void> Function() onRefresh;
  final Widget Function(T item) itemBuilder;
  final String emptyMessage;

  /// Lists that share this tab, including this one.
  final List<({String label, String route})> siblings;

  @override
  Widget build(BuildContext context) {
    final header = ContentWidth(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          SectionHeading(title: title, level: 1),
          if (siblings.isNotEmpty) ...[
            const SizedBox(height: 16),
            SegmentedButton<String>(
              showSelectedIcon: false,
              segments: [for (final s in siblings) ButtonSegment(value: s.route, label: Text(s.label))],
              selected: {route},
              onSelectionChanged: (selected) => context.go(selected.first),
            ),
          ],
          const SizedBox(height: 12),
          Wrap(
            spacing: 8,
            runSpacing: 4,
            children: [
              for (final option in [(value: null, label: 'All'), ...statuses])
                ChoiceChip(
                  label: Text(option.label),
                  selected: status == option.value,
                  onSelected: (_) => context.go(option.value == null ? route : '$route?status=${option.value}'),
                ),
            ],
          ),
        ],
      ),
    );

    return TopLevelScaffold(
      body: PaginatedListView<T>(
        value: value,
        header: header,
        padding: const EdgeInsets.fromLTRB(16, 16, 16, 32),
        separator: const SizedBox(height: 10),
        emptyMessage: status == null ? emptyMessage : 'Nothing here with this status.',
        itemBuilder: (_, item) => ContentWidth(child: itemBuilder(item)),
        onLoadMore: notifier.loadMore,
        onRetryLoadMore: notifier.retryLoadMore,
        onRefresh: onRefresh,
      ),
    );
  }
}

/// One item in a staff list: a title, a line under it, and its status.
class StaffListTile extends StatelessWidget {
  const StaffListTile({
    super.key,
    required this.title,
    required this.status,
    required this.statusLabel,
    required this.route,
    this.subtitle,
    this.preview,
  });

  final String title;
  final String? subtitle;
  final String? preview;
  final String status;
  final String statusLabel;
  final String route;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final muted = theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.onSurfaceVariant);
    return TappableCard(
      onTap: () => context.push(route),
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Expanded(
                  child: Text(title, style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w600)),
                ),
                const SizedBox(width: 8),
                StaffStatusPill(status: status, label: statusLabel),
              ],
            ),
            if (subtitle != null) ...[const SizedBox(height: 4), Text(subtitle!, style: muted)],
            if (preview != null) ...[
              const SizedBox(height: 8),
              Text(preview!, maxLines: 2, overflow: TextOverflow.ellipsis, style: theme.textTheme.bodyMedium),
            ],
          ],
        ),
      ),
    );
  }
}

/// Loading, error and pull-to-refresh around one item.
class StaffDetailScaffold<T> extends StatelessWidget {
  const StaffDetailScaffold({
    super.key,
    required this.title,
    required this.value,
    required this.onRefresh,
    required this.builder,
  });

  final String title;
  final AsyncValue<T> value;
  final Future<void> Function() onRefresh;
  final List<Widget> Function(T item) builder;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(title)),
      body: switch (value) {
        AsyncValue(:final value?) => RefreshIndicator(
          onRefresh: onRefresh,
          child: ListView(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsets.fromLTRB(16, 16, 16, 40),
            children: [
              ContentWidth(
                maxWidth: 760,
                child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: builder(value)),
              ),
            ],
          ),
        ),
        AsyncValue(:final error?) => ErrorView(error: error, onRetry: onRefresh),
        _ => const LoadingView(),
      },
    );
  }
}

/// Who sent a request, with one-tap ways to answer.
class ContactCard extends StatelessWidget {
  const ContactCard({super.key, required this.name, required this.email, this.phone});

  final String name;
  final String email;
  final String? phone;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return SurfaceCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Semantics(header: true, child: Text(name, style: theme.textTheme.titleLarge)),
          const SizedBox(height: 4),
          SelectableText(email),
          if (phone != null) SelectableText(phone!),
          const SizedBox(height: 14),
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: [
              OutlinedButton.icon(
                onPressed: () => openExternal(context, mailtoUri(email)),
                icon: const Icon(Icons.mail_outline),
                label: const Text('Email'),
              ),
              if (phone != null) ...[
                OutlinedButton.icon(
                  onPressed: () => openExternal(context, telUri(phone!)),
                  icon: const Icon(Icons.call_outlined),
                  label: const Text('Call'),
                ),
                OutlinedButton.icon(
                  onPressed: () => openExternal(context, whatsappUri(phone!)),
                  icon: const Icon(Icons.chat_outlined),
                  label: const Text('WhatsApp'),
                ),
              ],
            ],
          ),
        ],
      ),
    );
  }
}

/// A label with its value under it.
class DetailRow extends StatelessWidget {
  const DetailRow(this.label, this.value, {super.key});

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Padding(
      padding: const EdgeInsets.only(bottom: 14),
      child: MergeSemantics(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(label, style: theme.textTheme.labelMedium?.copyWith(color: theme.colorScheme.onSurfaceVariant)),
            const SizedBox(height: 2),
            Text(value, style: theme.textTheme.bodyLarge),
          ],
        ),
      ),
    );
  }
}

/// Runs a change, then reloads what is on screen and says how it went.
Future<void> runStaffAction(
  BuildContext context,
  WidgetRef ref,
  Future<void> Function(StaffRepository repository) action, {
  required String success,
}) async {
  final messenger = ScaffoldMessenger.of(context);
  try {
    await action(ref.read(staffRepositoryProvider));
    if (context.mounted) refreshStaffLists(ref);
    messenger.showSnackBar(SnackBar(content: Text(success)));
  } catch (error) {
    messenger.showSnackBar(SnackBar(content: Text(ApiException.messageOf(error))));
  }
}

/// The two request lists share a tab.
const requestLists = [
  (label: 'Enquiries', route: Routes.staffEnquiries),
  (label: 'Appointments', route: Routes.staffBookings),
];
