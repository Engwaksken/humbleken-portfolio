import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:humbleken_portfolio/core/theme/app_theme.dart';
import 'package:humbleken_portfolio/core/utils/links.dart';
import 'package:humbleken_portfolio/features/contact/presentation/contact_actions.dart';
import 'package:humbleken_portfolio/features/services/data/service_models.dart';
import 'package:humbleken_portfolio/features/services/presentation/services_screen.dart';
import 'package:humbleken_portfolio/features/site/data/site_models.dart';
import 'package:humbleken_portfolio/features/site/data/site_repository.dart';
import 'package:material_ui/material_ui.dart';

Future<void> pump(WidgetTester tester, Widget child, {SiteContact contact = const SiteContact(), double scale = 1}) {
  tester.view.physicalSize = const Size(720, 1612);
  tester.view.devicePixelRatio = 2;
  addTearDown(tester.view.reset);
  return tester.pumpWidget(
    ProviderScope(
      overrides: [siteProvider.overrideWith((ref) async => SiteConfig(brandName: 'HumbleKen', contact: contact))],
      child: MaterialApp(
        theme: AppTheme.light(),
        builder: (context, app) => MediaQuery(
          data: MediaQuery.of(context).copyWith(textScaler: TextScaler.linear(scale)),
          child: app!,
        ),
        home: Scaffold(
          body: SingleChildScrollView(padding: const EdgeInsets.all(20), child: child),
        ),
      ),
    ),
  );
}

ServiceCatalogue catalogue() {
  const names = ['Office Network', 'Website Design', 'Cloud Backup', 'Security Audit', 'Help Desk', 'Email Setup'];
  return ServiceCatalogue.fromJson({
    'data': [
      for (final (i, name) in names.indexed)
        {
          'id': i,
          'slug': 's$i',
          'name': name,
          'summary': 'Summary $i',
          'category': {'id': i % 2, 'name': 'Category ${i % 2}', 'slug': 'c${i % 2}'},
        },
    ],
    'categories': [
      {'id': 0, 'name': 'Category 0', 'slug': 'c0', 'description': 'About category 0'},
      {'id': 1, 'name': 'Category 1', 'slug': 'c1'},
    ],
  });
}

void main() {
  test('WhatsApp links carry a ready-made message', () {
    final uri = whatsappUri('+256 700 000 000', message: enquiryMessage('Web & Hosting'));
    expect(uri.path, '/256700000000');
    expect(uri.queryParameters['text'], 'Hello HumbleKen, I would like to ask about Web & Hosting.');
    expect(whatsappUri('+256 700 000 000').toString(), 'https://wa.me/256700000000');
  });

  testWidgets('the contact card offers WhatsApp, phone and business hours', (tester) async {
    await pump(
      tester,
      const DirectContactCard(),
      contact: const SiteContact(
        phone: '+256700000001',
        whatsapp: '+256700000002',
        businessHours: 'Mon-Sat: 8am - 6pm',
      ),
    );
    await tester.pumpAndSettle();
    expect(find.text('Chat on WhatsApp'), findsOneWidget);
    expect(find.text('Call me'), findsOneWidget);
    expect(find.text('Message'), findsOneWidget);
    expect(find.text('Mon-Sat: 8am - 6pm'), findsOneWidget);
  });

  testWidgets('without phone numbers the contact card opens the form instead', (tester) async {
    await pump(tester, const DirectContactCard());
    await tester.pumpAndSettle();
    expect(find.text('Send a message'), findsOneWidget);
    expect(find.text('Chat on WhatsApp'), findsNothing);
    expect(find.text('Call me'), findsNothing);
  });

  testWidgets('services can be searched and filtered', (tester) async {
    await pump(tester, ServiceFinder(catalogue: catalogue()));
    expect(find.text('Office Network'), findsOneWidget);
    expect(find.text('Website Design'), findsOneWidget);

    await tester.enterText(find.byType(TextField), 'website');
    await tester.pump();
    expect(find.text('1 service found'), findsOneWidget);
    expect(find.text('Office Network'), findsNothing);

    await tester.enterText(find.byType(TextField), 'plumbing');
    await tester.pump();
    await tester.tap(find.text('Show all services'));
    await tester.pump();
    expect(find.text('Office Network'), findsOneWidget);

    await tester.tap(find.text('Category 0'));
    await tester.pump();
    expect(find.text('About category 0'), findsOneWidget);
    expect(find.text('Office Network'), findsOneWidget);
    expect(find.text('Website Design'), findsNothing);
  });

  testWidgets('searching moves the box to the top, clear of the keyboard', (tester) async {
    await pump(
      tester,
      Column(
        children: [
          const SizedBox(height: 400),
          ServiceFinder(catalogue: catalogue()),
          const SizedBox(height: 1200),
        ],
      ),
    );
    expect(tester.getTopLeft(find.byType(TextField)).dy, greaterThan(400));
    await tester.tap(find.byType(TextField));
    await tester.pumpAndSettle(const Duration(milliseconds: 400));
    await tester.pumpAndSettle();
    expect(tester.getTopLeft(find.byType(TextField)).dy, lessThan(20));
  });

  testWidgets('contact controls fit with large text and meet the tap and contrast guidelines', (tester) async {
    final handle = tester.ensureSemantics();
    await pump(
      tester,
      Column(
        children: [
          const DirectContactCard(),
          const HelpCard(title: 'Need help?', text: 'Tell me about it.'),
          const ServiceActionBar(serviceId: 1, serviceName: 'Office Network'),
          ServiceFinder(catalogue: catalogue()),
        ],
      ),
      contact: const SiteContact(
        phone: '+256700000001',
        whatsapp: '+256700000002',
        businessHours: 'Mon-Sat: 8am - 6pm',
      ),
      scale: 1.6,
    );
    await tester.pumpAndSettle();
    expect(tester.takeException(), isNull);
    await expectLater(tester, meetsGuideline(androidTapTargetGuideline));
    await expectLater(tester, meetsGuideline(labeledTapTargetGuideline));
    await expectLater(tester, meetsGuideline(textContrastGuideline));
    handle.dispose();
  });
}
