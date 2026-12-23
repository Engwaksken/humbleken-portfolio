import 'dart:async';

import 'package:material_ui/material_ui.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/widgets/brand.dart';
import '../../../core/widgets/layout.dart';
import '../../../core/widgets/state_views.dart';
import '../../contact/presentation/contact_actions.dart';
import '../../pages/data/pages_repository.dart';
import '../../pages/presentation/page_content_view.dart';
import '../data/service_models.dart';
import '../data/services_repository.dart';
import 'service_card.dart';

class ServicesScreen extends ConsumerWidget {
  const ServicesScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final header = ref.watch(pageContentProvider('services'));
    final catalogue = ref.watch(serviceCatalogueProvider);

    Future<void> refresh() async {
      ref.invalidate(pageContentProvider('services'));
      try {
        ref.invalidate(serviceCatalogueProvider);
        await ref.read(serviceCatalogueProvider.future);
      } catch (_) {}
    }

    final page = header.value;
    final children = <Widget>[];

    switch (catalogue) {
      case AsyncValue(:final value?):
        children.addAll([
          if (value.services.isEmpty)
            const EmptyView(message: 'No services are listed yet.')
          else
            ServiceFinder(catalogue: value),
          const SizedBox(height: 28),
          // Below the services, so the search is the first thing people see.
          if (page != null) ...[PageContentView(page: page), const SizedBox(height: 28)],
          const HelpCard(
            title: 'Not sure what you need?',
            text: 'Describe the problem in your own words and I will point you to the right service.',
          ),
        ]);
      case AsyncValue(:final error?):
        children.add(ErrorView(error: error, onRetry: () => ref.invalidate(serviceCatalogueProvider)));
      default:
        children.add(const LoadingView(label: 'Loading services'));
    }

    return TopLevelScaffold(
      onBrand: true,
      body: BrandedPageBody(
        onRefresh: refresh,
        // The page header is optional decoration; fall back to a plain title.
        header: page != null ? PageHeader(page: page) : const GradientHeader(title: 'Services'),
        children: children,
      ),
    );
  }
}

/// The service list with a search box and category filters.
class ServiceFinder extends StatefulWidget {
  const ServiceFinder({super.key, required this.catalogue});

  final ServiceCatalogue catalogue;

  /// Below this many services everything is visible anyway, so search is hidden.
  static const searchFrom = 6;

  @override
  State<ServiceFinder> createState() => _ServiceFinderState();
}

class _ServiceFinderState extends State<ServiceFinder> {
  final _search = TextEditingController();
  final _searchFocus = FocusNode();
  Timer? _scrollTimer;
  String? _category;

  @override
  void initState() {
    super.initState();
    _searchFocus.addListener(() {
      if (_searchFocus.hasFocus) _showResults();
    });
  }

  /// Moves the search box to the top of the screen, so the keyboard does not hide the results.
  void _showResults() {
    _scrollTimer?.cancel();
    // Wait for the keyboard: until it is open there may be no room to scroll.
    _scrollTimer = Timer(const Duration(milliseconds: 350), () {
      Scrollable.ensureVisible(
        context,
        duration: MediaQuery.disableAnimationsOf(context) ? Duration.zero : const Duration(milliseconds: 250),
        curve: Curves.easeOut,
      );
    });
  }

  @override
  void dispose() {
    _scrollTimer?.cancel();
    _searchFocus.dispose();
    _search.dispose();
    super.dispose();
  }

  void _clear() => setState(() {
    _search.clear();
    _category = null;
  });

  /// Every word typed must appear in the name, summary or category.
  bool _matches(ServiceSummary service) {
    final text = '${service.name} ${service.summary ?? ''} ${service.category?.name ?? ''}'.toLowerCase();
    return _search.text.toLowerCase().split(RegExp(r'\s+')).every(text.contains);
  }

  @override
  Widget build(BuildContext context) {
    final groups = widget.catalogue.grouped();
    // A refresh can remove the chosen category.
    final selected = groups.where((g) => g.title == _category).firstOrNull;
    final results = [
      for (final group in selected == null ? groups : [selected]) ...group.services.where(_matches),
    ];
    final filtering = selected != null || _search.text.trim().isNotEmpty;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (widget.catalogue.services.length >= ServiceFinder.searchFrom) ...[
          // Room for the floating label when the box is at the top of the screen.
          const SizedBox(height: 8),
          TextField(
            controller: _search,
            focusNode: _searchFocus,
            textInputAction: TextInputAction.search,
            onChanged: (_) => setState(() {}),
            decoration: InputDecoration(
              labelText: 'What do you need help with?',
              hintText: 'For example Wi-Fi, website or backup',
              prefixIcon: const Icon(Icons.search_rounded),
              suffixIcon: _search.text.isEmpty
                  ? null
                  : IconButton(
                      tooltip: 'Clear search',
                      onPressed: () => setState(_search.clear),
                      icon: const Icon(Icons.close_rounded),
                    ),
            ),
          ),
          const SizedBox(height: 12),
        ],
        if (groups.length > 1) ...[
          SingleChildScrollView(
            scrollDirection: Axis.horizontal,
            clipBehavior: Clip.none,
            child: Row(
              children: [
                ChoiceChip(
                  label: const Text('All'),
                  selected: selected == null,
                  onSelected: (_) => setState(() => _category = null),
                ),
                for (final group in groups) ...[
                  const SizedBox(width: 8),
                  ChoiceChip(
                    label: Text(group.title),
                    selected: group == selected,
                    onSelected: (_) => setState(() => _category = group == selected ? null : group.title),
                  ),
                ],
              ],
            ),
          ),
          const SizedBox(height: 16),
        ],
        if (selected?.description != null) ...[
          Text(selected!.description!, style: Theme.of(context).textTheme.bodyMedium),
          const SizedBox(height: 16),
        ],
        if (filtering) ...[
          Semantics(
            container: true,
            liveRegion: true,
            child: Text(switch (results.length) {
              0 => 'No services match. Tell me what you need and I will let you know if I can help.',
              1 => '1 service found',
              final count => '$count services found',
            }, style: Theme.of(context).textTheme.bodyMedium),
          ),
          const SizedBox(height: 12),
          if (results.isEmpty)
            Align(
              alignment: Alignment.centerLeft,
              child: TextButton(onPressed: _clear, child: const Text('Show all services')),
            ),
        ],
        ResponsiveGrid(children: [for (final service in results) ServiceRow(service: service)]),
      ],
    );
  }
}
