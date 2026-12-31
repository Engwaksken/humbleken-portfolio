import 'package:material_ui/material_ui.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:humbleken_portfolio/app.dart';
import 'package:humbleken_portfolio/core/api/paginated.dart';
import 'package:humbleken_portfolio/core/auth/token_store.dart';
import 'package:humbleken_portfolio/features/articles/data/article_models.dart';
import 'package:humbleken_portfolio/features/articles/data/articles_repository.dart';
import 'package:humbleken_portfolio/features/chatbot/data/chat_repository.dart';
import 'package:humbleken_portfolio/features/chatbot/presentation/chat_screen.dart';
import 'package:humbleken_portfolio/features/feed/data/feed_models.dart';
import 'package:humbleken_portfolio/features/feed/data/feed_repository.dart';
import 'package:humbleken_portfolio/features/feed/presentation/feed_actions.dart';
import 'package:humbleken_portfolio/features/home/data/home_models.dart';
import 'package:humbleken_portfolio/features/pages/data/page_models.dart';
import 'package:humbleken_portfolio/features/pages/data/pages_repository.dart';
import 'package:humbleken_portfolio/features/projects/data/project_models.dart';
import 'package:humbleken_portfolio/features/projects/data/projects_repository.dart';
import 'package:humbleken_portfolio/features/services/data/service_models.dart';
import 'package:humbleken_portfolio/features/services/data/services_repository.dart';
import 'package:humbleken_portfolio/features/site/data/site_models.dart';
import 'package:humbleken_portfolio/features/site/data/site_repository.dart';

import 'package:share_plus/share_plus.dart';

import '../fixtures.dart';

class _Pages implements PagesRepository {
  @override
  Future<HomePage> home() async => HomePage.fromJson(homePageJson());

  @override
  Future<PageContent> page(String key) async => PageContent.fromJson({
    'key': key,
    'eyebrow': key,
    'title': 'Page $key',
    'intro': 'Intro for $key',
    'body': 'Body text',
    'steps': [
      {'title': 'First', 'text': 'Do this', 'image_url': null},
      {'title': null, 'text': 'Then this', 'image_url': null},
    ],
    'gallery': <Object>[],
  });
}

class _Services implements ServicesRepository {
  @override
  Future<ServiceCatalogue> catalogue() async => ServiceCatalogue.fromJson({
    'data': [
      {
        'id': 3,
        'slug': 'network-setup',
        'name': 'Network setup',
        'summary': 'Reliable networks',
        'category': {'id': 1, 'name': 'Infrastructure', 'slug': 'infrastructure'},
      },
    ],
    'categories': [
      {'id': 1, 'name': 'Infrastructure', 'slug': 'infrastructure', 'description': 'Networks and servers'},
    ],
  });

  @override
  Future<ServiceDetail> detail(String slug) async => ServiceDetail.fromJson({
    'id': 3,
    'slug': slug,
    'name': 'Network setup',
    'description': 'Full description',
    'delivery_method': 'On site',
    'estimated_duration': '2 days',
    'indicative_price': 'From KES 20,000',
    'video_embed_url': 'https://www.youtube.com/embed/abc',
  });
}

class _Projects implements ProjectsRepository {
  @override
  Future<Paginated<ProjectSummary>> list({int page = 1}) async => Paginated.fromJson({
    'data': [
      {'id': page, 'slug': 'p$page', 'title': 'Project page $page', 'technologies': <String>[]},
    ],
    'meta': {'current_page': page, 'last_page': 2, 'per_page': 1, 'total': 2},
  }, ProjectSummary.fromJson);

  @override
  Future<ProjectDetail> detail(String slug) async => ProjectDetail.fromJson({
    'id': 1,
    'slug': slug,
    'title': 'Project',
    'body_markdown': '# Hello\n\n[link](https://x.test)',
  });
}

class _Articles implements ArticlesRepository {
  @override
  Future<List<Taxon>> categories() async => const [Taxon(name: 'Networking', slug: 'networking')];

  @override
  Future<ArticleDetail> detail(String slug) async =>
      ArticleDetail.fromJson({'id': 1, 'slug': slug, 'title': 'Article', 'body_markdown': 'Body'});

  @override
  Future<Paginated<ArticleSummary>> list({int page = 1, ArticleQuery query = const ArticleQuery()}) async =>
      Paginated.fromJson({
        'data': <Object>[],
        'meta': {'current_page': 1, 'last_page': 1, 'per_page': 10, 'total': 0},
      }, ArticleSummary.fromJson);
}

class _Feed implements FeedRepository {
  @override
  Future<Paginated<FeedEntry>> list({int page = 1, String? type, String q = '', List<String>? items}) async {
    final all = [
      FeedEntry.fromJson({
        'type': 'article',
        'item': {'id': 3, 'slug': 'wifi-tips', 'title': 'Office Wi-Fi tips', 'reading_minutes': 4},
      })!,
      FeedEntry.fromJson({
        'type': 'project',
        'item': {'id': 3, 'slug': 'clinic', 'title': 'Clinic network'},
      })!,
    ].where((e) => (type == null || e.key.startsWith(type)) && (items == null || items.contains(e.key))).toList();
    return Paginated(
      items: all,
      meta: PageMeta(currentPage: 1, lastPage: 1, perPage: 10, total: all.length),
    );
  }
}

final shared = <ShareParams>[];

class _Chat implements ChatRepository {
  @override
  Future<String> send(List<ChatMessage> history) async => 'Try restarting the router. (${history.length})';
}

Future<void> pumpApp(WidgetTester tester, SiteConfig site) async {
  await tester.pumpWidget(
    ProviderScope(
      retry: (_, _) => null,
      overrides: [
        tokenStoreProvider.overrideWithValue(MemoryTokenStore()),
        siteProvider.overrideWith((ref) async => site),
        pagesRepositoryProvider.overrideWithValue(_Pages()),
        servicesRepositoryProvider.overrideWithValue(_Services()),
        projectsRepositoryProvider.overrideWithValue(_Projects()),
        articlesRepositoryProvider.overrideWithValue(_Articles()),
        feedRepositoryProvider.overrideWithValue(_Feed()),
        shareProvider.overrideWithValue((params) async => shared.add(params)),
        chatRepositoryProvider.overrideWithValue(_Chat()),
      ],
      child: const PortfolioApp(),
    ),
  );
  await tester.pumpAndSettle();
}

void main() {
  const site = SiteConfig(
    brandName: 'IT Problem Solver',
    contact: SiteContact(email: 'hello@example.test', whatsapp: '+254 700 000 000'),
    socialLinks: [SocialLink(platform: 'linkedin', url: 'https://linkedin.test/x')],
    features: SiteFeatures(chatbot: true),
  );

  testWidgets('every tab and pushed screen renders without errors', (tester) async {
    tester.view.physicalSize = const Size(1080, 2400);
    tester.view.devicePixelRatio = 3;
    addTearDown(tester.view.reset);

    await pumpApp(tester, site);
    expect(find.text('Turning complex IT challenges into simple solutions'), findsOneWidget);

    // Bottom navigation.
    await tester.tap(find.text('Services').last);
    await tester.pumpAndSettle();
    expect(find.text('Page services'), findsOneWidget);
    expect(find.text('Not sure what you need?'), findsOneWidget);

    await tester.ensureVisible(find.text('Network setup'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Network setup'));
    await tester.pumpAndSettle();
    await tester.ensureVisible(find.text('Request this service'));
    await tester.pumpAndSettle();
    expect(find.text('Request this service'), findsOneWidget);
    await tester.tap(find.text('Request this service'));
    await tester.pumpAndSettle();
    expect(find.text('Preferred date and time (required)'), findsOneWidget);
    expect(find.text('Network setup'), findsOneWidget, reason: 'service preselected in dropdown');

    // Validation runs client side before any request.
    await tester.ensureVisible(find.text('Request booking'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Request booking'));
    await tester.pumpAndSettle();
    expect(find.text('Enter your name.'), findsOneWidget);
    expect(find.text('Choose a preferred date and time.'), findsOneWidget);
    await tester.pageBack();
    await tester.pumpAndSettle();
    await tester.pageBack();
    await tester.pumpAndSettle();

    // Explore: articles and projects together.
    await tester.tap(find.text('Explore'));
    await tester.pumpAndSettle();
    expect(find.text('Office Wi-Fi tips'), findsOneWidget);
    expect(find.text('Clinic network'), findsOneWidget);

    // Save one, and find it under Saved.
    await tester.tap(find.byTooltip('Save').first);
    await tester.pumpAndSettle();
    await tester.ensureVisible(find.text('Saved'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Saved'));
    await tester.pumpAndSettle();
    expect(find.text('Office Wi-Fi tips'), findsOneWidget);
    expect(find.text('Clinic network'), findsNothing);
    await tester.tap(find.byTooltip('Share'));
    await tester.pumpAndSettle();
    expect(shared.single.text, 'Office Wi-Fi tips\nhttps://www.humbleken.com/articles/wifi-tips');
    await tester.tap(find.byTooltip('Remove from saved'));
    await tester.pumpAndSettle();
    expect(find.textContaining('Nothing saved yet'), findsOneWidget);

    // The separate lists are in the menu, with Explore still marked as the current tab.
    await tester.tap(find.byTooltip('Open navigation menu'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Work'));
    await tester.pumpAndSettle();
    expect(find.text('Project page 1'), findsOneWidget);
    expect(find.text('Project page 2'), findsOneWidget, reason: 'second page loads via the footer');

    expect(tester.widget<NavigationBar>(find.byType(NavigationBar)).selectedIndex, 2);

    await tester.tap(find.byTooltip('Open navigation menu'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Articles'));
    await tester.pumpAndSettle();
    expect(find.text('No articles have been published yet.'), findsOneWidget);
    expect(find.text('Networking'), findsOneWidget);

    await tester.tap(find.text('Account'));
    await tester.pumpAndSettle();
    expect(find.text('Create an account'), findsOneWidget);

    // Chatbot tab: a suggestion sends a question and shows the reply.
    await tester.tap(find.descendant(of: find.byType(NavigationBar), matching: find.text('Chat')));
    await tester.pumpAndSettle();
    expect(find.text('Hi! How can I help?'), findsOneWidget);
    expect(
      find.image(const AssetImage('assets/brand/favicon.png')),
      findsOneWidget,
      reason: 'avatar falls back to the bundled favicon',
    );
    await tester.tap(find.text(ChatScreen.suggestions.first));
    await tester.pumpAndSettle();
    expect(find.text(ChatScreen.suggestions.first), findsOneWidget, reason: 'question shown as a bubble');
    expect(find.text('Try restarting the router. (1)'), findsOneWidget);

    // Drawer -> Contact and Approach.
    await tester.tap(find.byTooltip('Open navigation menu'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Contact'));
    await tester.pumpAndSettle();
    expect(find.text('hello@example.test'), findsOneWidget);
    expect(find.text('LinkedIn'), findsOneWidget);
    await tester.pageBack();
    await tester.pumpAndSettle();

    await tester.tap(find.byTooltip('Open navigation menu'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('My approach'));
    await tester.pumpAndSettle();
    expect(find.text('Page approach'), findsOneWidget);
    expect(find.text('First'), findsOneWidget);

    expect(tester.takeException(), isNull);
  });

  testWidgets('hides Explore when the features are off', (tester) async {
    await pumpApp(
      tester,
      const SiteConfig(brandName: 'IT Problem Solver', features: SiteFeatures(projects: false, articles: false)),
    );
    final bar = find.byType(NavigationBar);
    expect(find.descendant(of: bar, matching: find.text('Explore')), findsNothing);
    expect(
      find.descendant(of: bar, matching: find.text('Chat')),
      findsNothing,
      reason: 'chatbot off by default',
    );
    expect(find.descendant(of: bar, matching: find.text('Account')), findsOneWidget);
  });

  testWidgets('shows the maintenance screen with a retry button', (tester) async {
    await pumpApp(
      tester,
      const SiteConfig(brandName: 'IT Problem Solver', maintenanceEnabled: true, maintenanceMessage: 'Back at 5pm'),
    );
    expect(find.text('Back at 5pm'), findsOneWidget);
    expect(find.text('Try again'), findsOneWidget);
    expect(find.byType(NavigationBar), findsNothing);
  });

  testWidgets('the start guide opens the feed on the chosen kind', (tester) async {
    await pumpApp(tester, site);
    await tester.ensureVisible(find.text('See my work'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('See my work'));
    await tester.pumpAndSettle();
    expect(find.text('Clinic network'), findsOneWidget);
    expect(find.text('Office Wi-Fi tips'), findsNothing);
  });

  testWidgets('the Explore feed meets tap target, label and contrast guidelines', (tester) async {
    final handle = tester.ensureSemantics();
    await pumpApp(tester, site);
    await tester.tap(find.text('Explore'));
    await tester.pumpAndSettle();
    await expectLater(tester, meetsGuideline(androidTapTargetGuideline));
    await expectLater(tester, meetsGuideline(labeledTapTargetGuideline));
    await expectLater(tester, meetsGuideline(textContrastGuideline));
    handle.dispose();
  });
}
