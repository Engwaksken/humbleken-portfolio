import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:humbleken_portfolio/app.dart';
import 'package:humbleken_portfolio/core/api/paginated.dart';
import 'package:humbleken_portfolio/core/auth/token_store.dart';
import 'package:humbleken_portfolio/core/router/app_router.dart';
import 'package:humbleken_portfolio/core/router/routes.dart';
import 'package:humbleken_portfolio/features/auth/data/auth_repository.dart';
import 'package:humbleken_portfolio/features/home/data/home_models.dart';
import 'package:humbleken_portfolio/features/pages/data/pages_repository.dart';
import 'package:humbleken_portfolio/features/site/data/site_models.dart';
import 'package:humbleken_portfolio/features/site/data/site_repository.dart';
import 'package:humbleken_portfolio/features/staff/data/staff_models.dart';
import 'package:humbleken_portfolio/features/staff/data/staff_repository.dart';
import 'package:material_ui/material_ui.dart';

import 'fixtures.dart';

AppUser _user(String role) => AppUser.fromJson({
  'id': 1,
  'name': 'Sam Staff',
  'email': 'sam@example.test',
  'email_verified': true,
  'role': role,
  'role_label': '${role[0].toUpperCase()}${role.substring(1)}',
  'can_manage_requests': role == 'administrator' || role == 'support',
  'can_manage_content': role == 'administrator' || role == 'editor',
});

class _Auth implements AuthRepository {
  _Auth(this.user, {this.second});

  final AppUser user;
  final TwoFactorRequired? second;
  final codes = <String?>[];
  int emailed = 0;

  @override
  Future<AppUser> currentUser() async => user;

  @override
  Future<SignInResult> login({required String email, required String password, String? code}) async {
    codes.add(code);
    if (second != null && code == null) return second!;
    return AuthResult(token: 'token', user: user);
  }

  @override
  Future<String> emailTwoFactorCode({required String email, required String password}) async {
    emailed++;
    return 'A sign-in code has been sent.';
  }

  @override
  Future<void> logout() async {}

  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

class _Pages implements PagesRepository {
  @override
  Future<HomePage> home() async => HomePage.fromJson(homePageJson());

  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

Paginated<T> _page<T>(List<T> items) => Paginated(
  items: items,
  meta: PageMeta(currentPage: 1, lastPage: 1, perPage: 20, total: items.length),
);

/// Behaves like the server for the few records it holds.
class _Staff implements StaffRepository {
  _Staff(this.user);

  final AppUser user;
  final calls = <String>[];
  String enquiryStatus = 'new';
  String articleStatus = 'draft';
  final replies = <Map<String, Object?>>[
    {'id': 1, 'body': 'It is broken', 'from_staff': false, 'author_name': 'Cara Customer'},
  ];

  StaffEnquiry get _enquiry => StaffEnquiry.fromJson({
    'id': 4,
    'name': 'Vera Visitor',
    'email': 'vera@example.test',
    'phone': '+256 700 000000',
    'message': 'My network is slow',
    'status': enquiryStatus,
    'status_label': enquiryStatus,
    'created_at': '2026-12-01T08:00:00+00:00',
  });

  StaffBooking get _booking => StaffBooking.fromJson({
    'id': 5,
    'reference': 'BK-TEST',
    'name': 'Ben Booker',
    'email': 'ben@example.test',
    'preferred_at': '2027-01-04T08:00:00+00:00',
    'status': 'confirmed',
    'status_label': 'Confirmed',
    'customer_note': 'See you at 10',
  });

  StaffTicket get _ticket => StaffTicket.fromJson({
    'id': 6,
    'subject': 'Printer offline',
    'status': 'open',
    'status_label': 'Open',
    'customer': {'name': 'Cara Customer', 'email': 'cara@example.test'},
    'replies': replies,
  });

  StaffContent get _article => StaffContent.fromJson({
    'id': 7,
    'title': 'Fixing slow networks',
    'status': articleStatus,
    'status_label': articleStatus,
    'is_live': articleStatus == 'published',
    'body_markdown': '## First step\n\nCheck the cables.',
  });

  @override
  Future<StaffOverview> overview() async => StaffOverview(
    requests: user.canManageRequests
        ? RequestCounts(newEnquiries: 2, newBookings: 1, openTickets: 4, upcoming: [_booking])
        : null,
    content: user.canManageContent
        ? const ContentCounts(draftArticles: 3, publishedArticles: 9, draftProjects: 0, publishedProjects: 5)
        : null,
  );

  @override
  Future<Paginated<StaffEnquiry>> enquiries({String? status, int page = 1}) async {
    calls.add('enquiries $status');
    return _page([_enquiry]);
  }

  @override
  Future<StaffEnquiry> enquiry(int id) async => _enquiry;

  @override
  Future<void> updateEnquiry(int id, String status) async => enquiryStatus = status;

  @override
  Future<Paginated<StaffBooking>> bookings({String? status, int page = 1}) async => _page([_booking]);

  @override
  Future<StaffBooking> booking(int id) async => _booking;

  @override
  Future<void> updateBooking(int id, {required String status, required String customerNote}) async =>
      calls.add('booking $id $status "$customerNote"');

  @override
  Future<Paginated<StaffTicket>> tickets({String? status, int page = 1}) async => _page([_ticket]);

  @override
  Future<StaffTicket> ticket(int id) async => _ticket;

  @override
  Future<void> updateTicket(int id, String status) async => calls.add('ticket $id $status');

  @override
  Future<void> replyToTicket(int id, String body, {required bool internal}) async => replies.add({
    'id': replies.length + 1,
    'body': body,
    'from_staff': true,
    'is_internal': internal,
    'author_name': 'Sam Staff',
  });

  @override
  Future<Paginated<StaffContent>> content(ContentType type, {String? status, int page = 1}) async => _page([_article]);

  @override
  Future<StaffContent> contentItem(ContentType type, int id) async => _article;

  @override
  Future<void> setPublished(ContentType type, int id, bool published) async =>
      articleStatus = published ? 'published' : 'draft';
}

late GoRouter _router;

Future<_Staff> _pump(WidgetTester tester, _Auth auth, {String? token = 'token'}) async {
  tester.view.physicalSize = const Size(1080, 2400);
  tester.view.devicePixelRatio = 3;
  addTearDown(tester.view.reset);

  final staff = _Staff(auth.user);
  await tester.pumpWidget(
    ProviderScope(
      retry: (_, _) => null,
      overrides: [
        tokenStoreProvider.overrideWithValue(MemoryTokenStore(token)),
        initialTokenProvider.overrideWithValue(token),
        siteProvider.overrideWith((ref) async => const SiteConfig(brandName: 'HumbleKen')),
        pagesRepositoryProvider.overrideWithValue(_Pages()),
        authRepositoryProvider.overrideWithValue(auth),
        staffRepositoryProvider.overrideWithValue(staff),
      ],
      child: const PortfolioApp(),
    ),
  );
  await tester.pumpAndSettle();
  _router = ProviderScope.containerOf(tester.element(find.byType(PortfolioApp))).read(routerProvider);
  return staff;
}

List<String> _tabs(WidgetTester tester) =>
    tester.widgetList<NavigationDestination>(find.byType(NavigationDestination)).map((d) => d.label).toList();

String get _path => _router.routeInformationProvider.value.uri.path;

Future<void> _signIn(WidgetTester tester) async {
  await tester.tap(find.text('Account'));
  await tester.pumpAndSettle();
  await tester.enterText(find.widgetWithText(TextFormField, 'Email'), 'sam@example.test');
  await tester.enterText(find.widgetWithText(TextFormField, 'Password'), 'password');
  await tester.tap(find.widgetWithText(FilledButton, 'Sign in'));
  await tester.pumpAndSettle();
}

void main() {
  const tabs = {
    'administrator': ['Overview', 'Requests', 'Tickets', 'Content', 'Account'],
    'support': ['Overview', 'Requests', 'Tickets', 'Account'],
    'editor': ['Overview', 'Content', 'Account'],
    'customer': ['Home', 'Services', 'Work', 'Articles', 'Account'],
  };

  for (final MapEntry(key: role, value: expected) in tabs.entries) {
    testWidgets('$role starts on the right screen with the right tabs', (tester) async {
      await _pump(tester, _Auth(_user(role)));

      expect(_tabs(tester), expected);
      expect(_path, role == 'customer' ? Routes.home : Routes.staff);
      expect(find.text('Waiting for you'), expected.contains('Requests') ? findsOneWidget : findsNothing);
      expect(find.text('Draft articles (9 published)'), expected.contains('Content') ? findsOneWidget : findsNothing);
      expect(tester.takeException(), isNull);
    });
  }

  test('screens are refused by role, and only once the role is known', () {
    String? go(String path, AppUser? user) => roleRedirect(path, AsyncData(user));

    expect(go('/staff/tickets/3', _user('support')), isNull);
    expect(go('/staff/tickets/3', _user('administrator')), isNull);
    expect(go('/staff/tickets/3', _user('editor')), Routes.staff);
    expect(go('/staff/articles', _user('support')), Routes.staff);
    expect(go('/staff', _user('customer')), Routes.home);
    expect(go('/staff', null), Routes.account);
    expect(go('/services', null), isNull);
    // A tapped notification while the app is still starting.
    expect(roleRedirect('/staff/tickets/3', const AsyncLoading()), isNull);
  });

  test('a user from an older server is treated as a customer', () {
    final user = AppUser.fromJson({'id': 1, 'name': 'A', 'email': 'a@b.c'});
    expect(user.isStaff, isFalse);
    expect(user.notificationEvents.keys, contains('ticket_reply'));
    expect(_user('support').notificationEvents.keys, contains('enquiry'));
    expect(_user('editor').notificationEvents, isEmpty);
  });

  testWidgets('staff sign in with an authenticator code and land on the dashboard', (tester) async {
    final auth = _Auth(_user('support'), second: const TwoFactorRequired(authenticatorApp: true, email: true));
    await _pump(tester, auth, token: null);
    await _signIn(tester);

    expect(find.text('Enter your code'), findsOneWidget);
    expect(auth.emailed, 0);
    await tester.ensureVisible(find.text('Continue'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Continue'));
    await tester.pumpAndSettle();
    expect(find.text('Enter your code.'), findsOneWidget);

    await tester.ensureVisible(find.text('Email me a code'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Email me a code'));
    await tester.pumpAndSettle();
    expect(auth.emailed, 1);
    expect(find.text('A sign-in code has been sent.'), findsOneWidget);

    await tester.enterText(find.widgetWithText(TextFormField, 'Code'), ' 123456 ');
    await tester.ensureVisible(find.text('Continue'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Continue'));
    await tester.pumpAndSettle();
    expect(auth.codes, [null, '123456']);
    expect(_path, Routes.staff);
    expect(find.text('Hello, Sam'), findsOneWidget);
  });

  testWidgets('a code is emailed at once when that is the only method', (tester) async {
    final auth = _Auth(_user('editor'), second: const TwoFactorRequired(authenticatorApp: false, email: true));
    await _pump(tester, auth, token: null);
    await _signIn(tester);

    expect(auth.emailed, 1);
    expect(find.text('A sign-in code has been sent.'), findsOneWidget);
    await tester.ensureVisible(find.text('Use another account'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Use another account'));
    await tester.pumpAndSettle();
    expect(find.text('Welcome back'), findsOneWidget);
  });

  testWidgets('customers are never asked for a code', (tester) async {
    final auth = _Auth(_user('customer'));
    await _pump(tester, auth, token: null);
    await tester.tap(find.text('Account'));
    await tester.pumpAndSettle();
    expect(find.text('Code'), findsNothing);
  });

  testWidgets('support opens new enquiries from the dashboard and changes the status', (tester) async {
    final staff = await _pump(tester, _Auth(_user('support')));

    await tester.tap(find.text('New enquiries'));
    await tester.pumpAndSettle();
    expect(staff.calls, contains('enquiries new'));

    await tester.tap(find.text('Vera Visitor'));
    await tester.pumpAndSettle();
    expect(find.text('WhatsApp'), findsOneWidget);
    await tester.tap(find.widgetWithText(ChoiceChip, 'In progress'));
    await tester.pumpAndSettle();
    expect(staff.enquiryStatus, 'in_progress');
    expect(find.text('Marked as in progress.'), findsOneWidget);

    await tester.pageBack();
    await tester.pumpAndSettle();
    await tester.tap(find.text('Appointments'));
    await tester.pumpAndSettle();
    expect(_path, Routes.staffBookings);
    expect(find.text('Ben Booker'), findsOneWidget);
  });

  testWidgets('an appointment is saved with its status and note together', (tester) async {
    final staff = await _pump(tester, _Auth(_user('administrator')));
    _router.go('${Routes.staffBookings}/5');
    await tester.pumpAndSettle();

    await tester.ensureVisible(find.text('Save'));
    await tester.tap(find.widgetWithText(ChoiceChip, 'Completed'));
    await tester.enterText(find.byType(TextField), 'Thank you');
    await tester.pumpAndSettle();
    await tester.ensureVisible(find.text('Save'));
    await tester.tap(find.text('Save'));
    await tester.pumpAndSettle();
    expect(staff.calls, contains('booking 5 completed "Thank you"'));
  });

  testWidgets('a ticket gets an internal note, then a reply to the customer', (tester) async {
    final staff = await _pump(tester, _Auth(_user('support')));
    _router.go('${Routes.staffTickets}/6');
    await tester.pumpAndSettle();
    expect(find.text('Cara Customer'), findsOneWidget, reason: 'the customer is named, not "You"');

    await tester.tap(find.byType(Switch));
    await tester.pumpAndSettle();
    expect(find.text('The customer will not see this'), findsOneWidget);
    await tester.enterText(find.byType(TextField), 'Check the spooler');
    await tester.tap(find.byTooltip('Add note'));
    await tester.pumpAndSettle();
    expect(staff.replies.last['is_internal'], isTrue);
    expect(find.text('Sam Staff (internal note)'), findsOneWidget);

    // The switch goes back off, so the next message reaches the customer.
    await tester.enterText(find.byType(TextField), 'Please restart it');
    await tester.tap(find.byTooltip('Send reply'));
    await tester.pumpAndSettle();
    expect(staff.replies.last['is_internal'], isFalse);

    await tester.tap(find.byTooltip('Change status'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Closed'));
    await tester.pumpAndSettle();
    expect(staff.calls, contains('ticket 6 closed'));
  });

  testWidgets('an editor previews a draft and publishes it after confirming', (tester) async {
    final staff = await _pump(tester, _Auth(_user('editor')));
    await tester.tap(find.text('Content').last);
    await tester.pumpAndSettle();
    await tester.tap(find.text('Fixing slow networks'));
    await tester.pumpAndSettle();
    expect(find.text('First step', findRichText: true), findsOneWidget);

    await tester.tap(find.text('Publish'));
    await tester.pumpAndSettle();
    expect(staff.articleStatus, 'draft', reason: 'waits for confirmation');
    await tester.tap(find.text('Publish').last);
    await tester.pumpAndSettle();
    expect(staff.articleStatus, 'published');
    expect(find.text('Unpublish'), findsOneWidget);
  });

  testWidgets('the staff account screen has no tickets or account deletion', (tester) async {
    await _pump(tester, _Auth(_user('support')));
    await tester.tap(find.text('Account').last);
    await tester.pumpAndSettle();

    expect(find.text('Support'), findsOneWidget);
    expect(find.text('New enquiries'), findsOneWidget, reason: 'staff alert settings');
    expect(find.text('Open the admin panel'), findsOneWidget);
    expect(find.text('Delete my account'), findsNothing);
    expect(find.text('New ticket'), findsNothing);
  });

  testWidgets('signing out from the staff area returns to the public app', (tester) async {
    await _pump(tester, _Auth(_user('administrator')));
    await tester.tap(find.text('Account').last);
    await tester.pumpAndSettle();
    await tester.tap(find.text('Sign out'));
    await tester.pumpAndSettle();
    await tester.tap(find.widgetWithText(FilledButton, 'Sign out'));
    await tester.pumpAndSettle();

    expect(_tabs(tester), contains('Home'));
    _router.go(Routes.staff);
    await tester.pumpAndSettle();
    expect(_path, isNot(Routes.staff));
    expect(find.text('Welcome back'), findsOneWidget);
  });

  testWidgets('staff can still browse the site from the menu', (tester) async {
    await _pump(tester, _Auth(_user('administrator')));
    await tester.tap(find.byTooltip('Open navigation menu'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Home'));
    await tester.pumpAndSettle();

    expect(_path, Routes.home);
    expect(_tabs(tester), contains('Overview'));
  });
}
