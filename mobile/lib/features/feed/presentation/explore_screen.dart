import 'dart:async';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../../core/api/paginated_notifier.dart';
import '../../../core/router/routes.dart';
import '../../../core/widgets/brand.dart';
import '../../../core/widgets/layout.dart';
import '../../../core/widgets/paginated_list_view.dart';
import '../../site/data/site_repository.dart';
import '../data/feed_models.dart';
import '../data/feed_repository.dart';
import '../data/saved_items.dart';
import 'feed_card.dart';

/// Articles and projects in one scrolling feed. The chosen filter is part of
/// the address, so shortcuts elsewhere can open it on, say, projects.
class ExploreScreen extends ConsumerStatefulWidget {
  const ExploreScreen({super.key, this.filter = FeedFilter.all});

  final FeedFilter filter;

  @override
  ConsumerState<ExploreScreen> createState() => _ExploreScreenState();
}

class _ExploreScreenState extends ConsumerState<ExploreScreen> {
  final _search = TextEditingController();
  Timer? _debounce;
  String _q = '';

  @override
  void dispose() {
    _debounce?.cancel();
    _search.dispose();
    super.dispose();
  }

  void _onChanged(String text) {
    _debounce?.cancel();
    _debounce = Timer(const Duration(milliseconds: 450), () => _apply(text));
  }

  void _apply(String text) {
    _debounce?.cancel();
    if (text.trim() != _q) setState(() => _q = text.trim());
  }

  @override
  Widget build(BuildContext context) {
    final filter = widget.filter;
    final provider = feedProvider((filter: filter, q: _q));
    final notifier = ref.read(provider.notifier);
    final features = ref.watch(siteConfigProvider.select((s) => s.features));
    final saved = ref.watch(savedItemsProvider);

    var value = ref.watch(provider);
    if (filter == FeedFilter.saved && value.hasValue) {
      // Items taken off the list go at once, before the server answers.
      final state = value.requireValue;
      value = AsyncData<PaginatedState<FeedEntry>>(
        state.copyWith(items: state.items.where((entry) => saved.contains(entry.key)).toList()),
      );
    }

    return TopLevelScaffold(
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 0),
            child: ContentWidth(
              maxWidth: 680,
              child: TextField(
                controller: _search,
                textInputAction: TextInputAction.search,
                onChanged: _onChanged,
                onSubmitted: _apply,
                decoration: InputDecoration(
                  labelText: 'Search articles and projects',
                  prefixIcon: const Icon(Icons.search),
                  suffixIcon: ListenableBuilder(
                    listenable: _search,
                    builder: (context, _) => _search.text.isEmpty
                        ? const SizedBox.shrink()
                        : IconButton(
                            tooltip: 'Clear search',
                            icon: const Icon(Icons.clear),
                            onPressed: () {
                              _search.clear();
                              _apply('');
                            },
                          ),
                  ),
                ),
              ),
            ),
          ),
          Semantics(
            container: true,
            label: 'Filter the feed',
            child: SingleChildScrollView(
              scrollDirection: Axis.horizontal,
              padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
              child: Row(
                spacing: 8,
                children: [
                  for (final option in FeedFilter.values)
                    if ((option != FeedFilter.article || features.articles) &&
                        (option != FeedFilter.project || features.projects))
                      ChoiceChip(
                        label: Text(option.label),
                        showCheckmark: false,
                        selected: filter == option,
                        onSelected: (_) => context.go(Routes.exploreFor(option.name)),
                      ),
                ],
              ),
            ),
          ),
          Expanded(
            child: PaginatedListView(
              value: value,
              separator: const SizedBox(height: 16),
              emptyMessage: switch (filter) {
                _ when _q.isNotEmpty => 'Nothing matches "$_q". Try a different word.',
                FeedFilter.saved => 'Nothing saved yet. Tap the bookmark on an article or project to keep it here.',
                _ => 'Nothing has been published yet.',
              },
              itemBuilder: (context, entry) => ContentWidth(maxWidth: 680, child: FeedCard(entry: entry)),
              onLoadMore: notifier.loadMore,
              onRetryLoadMore: notifier.retryLoadMore,
              onRefresh: () async {
                try {
                  ref.invalidate(provider);
                  await ref.read(provider.future);
                } catch (_) {}
              },
            ),
          ),
        ],
      ),
    );
  }
}
