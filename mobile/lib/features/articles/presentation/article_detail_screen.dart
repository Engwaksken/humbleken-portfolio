import 'package:material_ui/material_ui.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/widgets/app_network_image.dart';
import '../../../core/widgets/layout.dart';
import '../../../core/widgets/markdown_view.dart';
import '../../../core/widgets/state_views.dart';
import '../../../core/widgets/tappable_card.dart';
import '../../contact/presentation/contact_actions.dart';
import '../../feed/data/feed_models.dart';
import '../../feed/presentation/feed_actions.dart';
import '../data/article_models.dart';
import '../data/articles_repository.dart';
import 'article_card.dart';

class ArticleDetailScreen extends ConsumerWidget {
  const ArticleDetailScreen({super.key, required this.slug});

  final String slug;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final article = ref.watch(articleDetailProvider(slug));
    return Scaffold(
      appBar: brandedAppBar(
        context,
        actions: [
          if (article.value case final value?) ...[
            SaveButton(entry: ArticleEntry(value), color: Colors.white),
            ShareButton(entry: ArticleEntry(value), color: Colors.white),
            const SizedBox(width: 4),
          ],
        ],
      ),
      body: switch (article) {
        AsyncValue(:final value?) => _ArticleBody(article: value),
        AsyncValue(:final error?) => ErrorView(
          error: error,
          onRetry: () => ref.invalidate(articleDetailProvider(slug)),
        ),
        _ => const LoadingView(label: 'Loading article'),
      },
    );
  }
}

class _ArticleBody extends StatelessWidget {
  const _ArticleBody({required this.article});

  final ArticleDetail article;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final meta = articleMetaLine(article);
    return BrandedPageBody(
      maxWidth: 760,
      header: GradientHeader(
        eyebrow: [article.category?.name, if (meta.isNotEmpty) meta].whereType<String>().join(' · '),
        title: article.title,
      ),
      children: [
        if (article.tags.isNotEmpty) ...[
          Semantics(
            label: 'Tags: ${article.tags.map((t) => t.name).join(', ')}',
            excludeSemantics: true,
            child: Wrap(
              spacing: 6,
              runSpacing: 6,
              children: [for (final tag in article.tags) InfoPill(label: '#${tag.name}')],
            ),
          ),
        ],
        if (article.imageUrl != null) ...[
          const SizedBox(height: 16),
          ClipRRect(
            borderRadius: BorderRadius.circular(20),
            child: AppNetworkImage(url: article.imageUrl!, semanticLabel: article.imageAlt, aspectRatio: 16 / 9),
          ),
        ],
        const SizedBox(height: 20),
        if (article.bodyMarkdown != null)
          MarkdownView(data: article.bodyMarkdown!)
        else if (article.excerpt != null)
          Text(article.excerpt!, style: theme.textTheme.bodyLarge),
        const SizedBox(height: 36),
        HelpCard(
          title: 'Need help with this?',
          text: 'I can look at your setup and suggest a practical fix.',
          topic: 'your article "${article.title}"',
        ),
      ],
    );
  }
}
