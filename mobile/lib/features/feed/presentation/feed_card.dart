import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../../core/theme/app_theme.dart';
import '../../../core/utils/format.dart';
import '../../../core/widgets/app_network_image.dart';
import '../../../core/widgets/layout.dart';
import '../../../core/widgets/tappable_card.dart';
import '../../articles/presentation/article_card.dart';
import '../data/feed_models.dart';
import 'feed_actions.dart';

/// A post in the Explore feed: what it is, a summary, its picture, and save and
/// share buttons. The buttons sit outside the tappable part, so screen readers
/// announce them separately.
class FeedCard extends StatelessWidget {
  const FeedCard({super.key, required this.entry});

  final FeedEntry entry;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;
    final radius = BorderRadius.circular(AppTheme.radius);

    final (icon, kind, meta, text, image, tags) = switch (entry) {
      ArticleEntry(:final article) => (
        Icons.article_outlined,
        article.category == null ? 'Article' : 'Article in ${article.category!.name}',
        articleMetaLine(article),
        article.excerpt,
        article.imageUrl,
        const <String>[],
      ),
      ProjectEntry(:final project) => (
        Icons.work_outline_rounded,
        'Project',
        project.publishedAt == null ? '' : formatDate(project.publishedAt),
        project.summary,
        project.imageUrl,
        project.technologies.take(4).toList(),
      ),
    };

    return DecoratedBox(
      decoration: BoxDecoration(borderRadius: radius, boxShadow: BrandTokens.of(context).cardShadow),
      child: Material(
        color: scheme.surfaceContainerLowest,
        shape: RoundedRectangleBorder(
          borderRadius: radius,
          side: BorderSide(color: scheme.outlineVariant.withValues(alpha: 0.7)),
        ),
        clipBehavior: Clip.antiAlias,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            MergeSemantics(
              child: Semantics(
                link: true,
                child: InkWell(
                  onTap: () => context.push(entry.route),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      Padding(
                        padding: const EdgeInsets.fromLTRB(16, 16, 16, 14),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Row(
                              children: [
                                IconBadge(icon: icon, size: 40),
                                const SizedBox(width: 12),
                                Expanded(
                                  child: Column(
                                    crossAxisAlignment: CrossAxisAlignment.start,
                                    children: [
                                      Text(kind, style: theme.textTheme.labelLarge),
                                      if (meta.isNotEmpty) Text(meta, style: theme.textTheme.bodySmall),
                                    ],
                                  ),
                                ),
                              ],
                            ),
                            const SizedBox(height: 14),
                            Text(entry.title, style: theme.textTheme.titleMedium?.copyWith(fontSize: 18)),
                            if (text != null) ...[
                              const SizedBox(height: 6),
                              Text(
                                text,
                                maxLines: 3,
                                overflow: TextOverflow.ellipsis,
                                style: theme.textTheme.bodyMedium,
                              ),
                            ],
                            if (tags.isNotEmpty) ...[
                              const SizedBox(height: 12),
                              Wrap(spacing: 6, runSpacing: 6, children: [for (final tag in tags) InfoPill(label: tag)]),
                            ],
                          ],
                        ),
                      ),
                      if (image != null) AppNetworkImage(url: image, aspectRatio: 16 / 9),
                    ],
                  ),
                ),
              ),
            ),
            if (image == null) const Divider(height: 1),
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
              child: Row(
                children: [
                  SaveButton(entry: entry),
                  ShareButton(entry: entry),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}
