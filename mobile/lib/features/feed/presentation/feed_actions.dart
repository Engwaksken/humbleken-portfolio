import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:share_plus/share_plus.dart';

import '../data/feed_models.dart';
import '../data/saved_items.dart';

/// Opens the phone's share sheet. A provider so tests can replace it.
final shareProvider = Provider<Future<void> Function(ShareParams)>(
  (ref) =>
      (params) => SharePlus.instance.share(params),
);

class SaveButton extends ConsumerWidget {
  const SaveButton({super.key, required this.entry, this.color});

  final FeedEntry entry;
  final Color? color;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final saved = ref.watch(savedItemsProvider.select((keys) => keys.contains(entry.key)));
    return IconButton(
      tooltip: saved ? 'Remove from saved' : 'Save',
      isSelected: saved,
      color: color ?? (saved ? Theme.of(context).colorScheme.primary : null),
      icon: Icon(saved ? Icons.bookmark_rounded : Icons.bookmark_border_rounded),
      onPressed: () {
        HapticFeedback.selectionClick();
        final now = ref.read(savedItemsProvider.notifier).toggle(entry.key);
        ScaffoldMessenger.maybeOf(context)
          ?..hideCurrentSnackBar()
          ..showSnackBar(
            SnackBar(
              duration: const Duration(seconds: 2),
              content: Text(now ? 'Saved. Find it under Explore, Saved.' : 'Removed from saved.'),
            ),
          );
      },
    );
  }
}

class ShareButton extends ConsumerWidget {
  const ShareButton({super.key, required this.entry, this.color});

  final FeedEntry entry;
  final Color? color;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    return IconButton(
      tooltip: 'Share',
      color: color,
      icon: const Icon(Icons.share_outlined),
      onPressed: () async {
        final messenger = ScaffoldMessenger.maybeOf(context);
        // iPads point the share sheet at the button.
        final box = context.findRenderObject() as RenderBox?;
        final origin = box == null ? null : box.localToGlobal(Offset.zero) & box.size;
        try {
          await ref.read(shareProvider)(
            ShareParams(text: '${entry.title}\n${entry.webUrl}', subject: entry.title, sharePositionOrigin: origin),
          );
        } catch (_) {
          messenger?.showSnackBar(const SnackBar(content: Text('Sharing is not available on this device.')));
        }
      },
    );
  }
}
