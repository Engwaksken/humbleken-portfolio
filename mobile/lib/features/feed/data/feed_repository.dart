import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/api/api_client.dart';
import '../../../core/api/paginated.dart';
import '../../../core/api/paginated_notifier.dart';
import 'feed_models.dart';
import 'saved_items.dart';

class FeedRepository {
  FeedRepository(this._api);
  final ApiClient _api;

  /// Articles and projects, newest first. [items] limits it to those keys.
  Future<Paginated<FeedEntry>> list({int page = 1, String? type, String q = '', List<String>? items}) async {
    final json = await _api.get(
      'feed',
      query: {'page': page, 'type': type, 'q': q.isEmpty ? null : q, 'items': items?.join(',')},
    );
    final raw = Paginated.fromJson(json, FeedEntry.fromJson);
    return Paginated(items: raw.items.nonNulls.toList(), meta: raw.meta);
  }
}

final feedRepositoryProvider = Provider<FeedRepository>((ref) => FeedRepository(ref.watch(apiClientProvider)));

class FeedNotifier extends PaginatedNotifier<FeedEntry> {
  FeedNotifier(this.query);
  final FeedQuery query;

  @override
  Future<PaginatedState<FeedEntry>> build() {
    // Saving something elsewhere brings it into this list.
    if (query.filter == FeedFilter.saved) ref.watch(savedItemsProvider);
    return super.build();
  }

  @override
  Future<Paginated<FeedEntry>> fetchPage(int page) async {
    final repository = ref.read(feedRepositoryProvider);
    if (query.filter != FeedFilter.saved) {
      final type = query.filter == FeedFilter.all ? null : query.filter.name;
      return repository.list(page: page, type: type, q: query.q);
    }
    final saved = ref.read(savedItemsProvider);
    if (saved.isEmpty) {
      return const Paginated(items: [], meta: PageMeta(currentPage: 1, lastPage: 1, perPage: 0, total: 0));
    }
    return repository.list(page: page, q: query.q, items: saved);
  }
}

final feedProvider = AsyncNotifierProvider.autoDispose.family<FeedNotifier, PaginatedState<FeedEntry>, FeedQuery>(
  FeedNotifier.new,
);
