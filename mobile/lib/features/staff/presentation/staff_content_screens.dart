import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../../../core/config/app_config.dart';
import '../../../core/utils/format.dart';
import '../../../core/utils/links.dart';
import '../../../core/widgets/layout.dart';
import '../../../core/widgets/markdown_view.dart';
import '../data/staff_models.dart';
import '../data/staff_repository.dart';
import 'staff_widgets.dart';

class StaffContentListScreen extends ConsumerWidget {
  const StaffContentListScreen({super.key, required this.type, this.status});

  final ContentType type;
  final String? status;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final provider = staffContentProvider((type: type, status: status));
    return StaffListScaffold(
      title: 'Content',
      siblings: [for (final t in ContentType.values) (label: t.label, route: t.route)],
      route: type.route,
      status: status,
      statuses: contentStatuses,
      value: ref.watch(provider),
      notifier: ref.read(provider.notifier),
      onRefresh: () async {
        ref
          ..invalidate(staffOverviewProvider)
          ..invalidate(provider);
        try {
          await ref.read(provider.future);
        } catch (_) {}
      },
      emptyMessage: 'No ${type.label.toLowerCase()} yet. Write the first one in the admin panel.',
      itemBuilder: (item) => StaffListTile(
        title: item.title,
        subtitle: 'Updated ${formatDateTime(item.updatedAt)}',
        preview: item.summary,
        status: _pillStatus(item),
        statusLabel: item.statusLabel,
        route: '${type.route}/${item.id}',
      ),
    );
  }
}

/// Scheduled items are "published" with a future date; do not colour them as live.
String _pillStatus(StaffContent item) => item.isDraft || item.isLive ? item.status : 'scheduled';

/// A preview of the text with publish or unpublish. Writing happens in the
/// admin panel, which has the full editor and image uploads.
class StaffContentScreen extends ConsumerStatefulWidget {
  const StaffContentScreen({super.key, required this.type, required this.id});

  final ContentType type;
  final int id;

  @override
  ConsumerState<StaffContentScreen> createState() => _StaffContentScreenState();
}

class _StaffContentScreenState extends ConsumerState<StaffContentScreen> {
  bool _saving = false;

  Future<void> _setPublished(StaffContent item, bool publish) async {
    final name = widget.type.singular;
    final future = item.publishedAt?.isAfter(DateTime.now()) ?? false;
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text(publish ? 'Publish this $name?' : 'Take this $name off the website?'),
        content: Text(
          !publish
              ? 'It becomes a draft that only staff can see. You can publish it again at any time.'
              : future
              ? 'It will appear on the website and in the app on ${formatDateTime(item.publishedAt)}, the date already set for it.'
              : 'Everyone will be able to read it on the website and in the app.',
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Cancel')),
          FilledButton(
            onPressed: () => Navigator.pop(context, true),
            child: Text(publish ? 'Publish' : 'Make it a draft'),
          ),
        ],
      ),
    );
    if (confirmed != true || !mounted) return;

    setState(() => _saving = true);
    await runStaffAction(
      context,
      ref,
      (staff) => staff.setPublished(widget.type, item.id, publish),
      success: !publish
          ? 'It is now a draft.'
          : future
          ? 'Scheduled.'
          : 'Published.',
    );
    if (mounted) setState(() => _saving = false);
  }

  @override
  Widget build(BuildContext context) {
    final provider = staffContentItemProvider((type: widget.type, id: widget.id));
    return StaffDetailScaffold(
      title: 'Preview',
      value: ref.watch(provider),
      onRefresh: () async {
        ref.invalidate(provider);
        try {
          await ref.read(provider.future);
        } catch (_) {}
      },
      builder: (item) => [
        SectionHeading(title: item.title, level: 1, subtitle: item.summary),
        const SizedBox(height: 12),
        Wrap(
          spacing: 12,
          runSpacing: 6,
          crossAxisAlignment: WrapCrossAlignment.center,
          children: [
            StaffStatusPill(status: _pillStatus(item), label: item.statusLabel),
            if (!item.isDraft && item.publishedAt != null) Text(formatDateTime(item.publishedAt)),
          ],
        ),
        const SizedBox(height: 16),
        Wrap(
          spacing: 8,
          runSpacing: 8,
          children: [
            if (item.isDraft)
              FilledButton.icon(
                onPressed: _saving ? null : () => _setPublished(item, true),
                icon: const Icon(Icons.publish_outlined),
                label: const Text('Publish'),
              )
            else
              OutlinedButton.icon(
                onPressed: _saving ? null : () => _setPublished(item, false),
                icon: const Icon(Icons.unpublished_outlined),
                label: const Text('Unpublish'),
              ),
            OutlinedButton.icon(
              onPressed: () => openExternalUrl(
                context,
                AppConfig.adminUrl('${widget.type.name}?tableAction=edit&tableActionRecord=${item.id}'),
              ),
              icon: const Icon(Icons.edit_outlined),
              label: const Text('Edit in the admin panel'),
            ),
          ],
        ),
        const Divider(height: 40),
        MarkdownView(data: item.bodyMarkdown),
      ],
    );
  }
}
