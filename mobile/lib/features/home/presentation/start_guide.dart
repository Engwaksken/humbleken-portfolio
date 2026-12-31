import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../../core/router/routes.dart';
import '../../../core/widgets/layout.dart';
import '../../site/data/site_repository.dart';

/// "What do you need help with?": round shortcuts that lead a new visitor to
/// the right screen. Mirrors the website's start guide.
class StartGuide extends ConsumerWidget {
  const StartGuide({super.key, required this.heading});

  final String heading;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;
    final features = ref.watch(siteConfigProvider.select((s) => s.features));
    final choices = [
      (Icons.build_outlined, 'Fix a problem', () => context.push(Routes.contact)),
      (Icons.design_services_outlined, 'Find a service', () => context.go(Routes.services)),
      (Icons.event_available_outlined, 'Book a talk', () => context.push(Routes.booking)),
      if (features.chatbot) (Icons.forum_outlined, 'Ask a question', () => context.go(Routes.assistant)),
      if (features.projects)
        (Icons.work_outline_rounded, 'See my work', () => context.go(Routes.exploreFor('project'))),
      if (features.articles) (Icons.menu_book_outlined, 'Read advice', () => context.go(Routes.exploreFor('article'))),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: kPagePadding),
          child: ContentWidth(
            child: SizedBox(
              width: double.infinity,
              child: Semantics(header: true, child: Text(heading, style: theme.textTheme.titleLarge)),
            ),
          ),
        ),
        const SizedBox(height: 12),
        SingleChildScrollView(
          scrollDirection: Axis.horizontal,
          padding: const EdgeInsets.symmetric(horizontal: kPagePadding - 8),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              for (final (icon, label, open) in choices)
                MergeSemantics(
                  child: Semantics(
                    button: true,
                    child: InkWell(
                      borderRadius: BorderRadius.circular(16),
                      onTap: open,
                      child: SizedBox(
                        width: 80, // A little of the next one shows, so the row reads as scrollable.
                        child: Padding(
                          padding: const EdgeInsets.all(6),
                          child: Column(
                            children: [
                              Container(
                                width: 64,
                                height: 64,
                                decoration: BoxDecoration(
                                  shape: BoxShape.circle,
                                  color: scheme.primary.withValues(alpha: 0.1),
                                  border: Border.all(color: scheme.primary.withValues(alpha: 0.45), width: 2),
                                ),
                                child: Icon(icon, size: 28, color: scheme.primary),
                              ),
                              const SizedBox(height: 8),
                              Text(
                                label,
                                textAlign: TextAlign.center,
                                style: theme.textTheme.labelMedium?.copyWith(color: scheme.onSurface),
                              ),
                            ],
                          ),
                        ),
                      ),
                    ),
                  ),
                ),
            ],
          ),
        ),
      ],
    );
  }
}
