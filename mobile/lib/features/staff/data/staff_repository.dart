import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/api/api_client.dart';
import '../../../core/api/paginated.dart';
import '../../../core/api/paginated_notifier.dart';
import '../../../core/auth/token_store.dart';
import '../../../core/utils/json.dart';
import 'staff_models.dart';

/// `/staff/*`: the server checks the role on every call.
class StaffRepository {
  StaffRepository(this._api);
  final ApiClient _api;

  Future<StaffOverview> overview() async => StaffOverview.fromJson(asMap((await _api.get('staff/overview'))['data']));

  Future<Paginated<StaffEnquiry>> enquiries({String? status, int page = 1}) =>
      _list('enquiries', status, page, StaffEnquiry.fromJson);

  Future<StaffEnquiry> enquiry(int id) => _one('enquiries/$id', StaffEnquiry.fromJson);

  Future<void> updateEnquiry(int id, String status) => _api.put('staff/enquiries/$id', data: {'status': status});

  Future<Paginated<StaffBooking>> bookings({String? status, int page = 1}) =>
      _list('bookings', status, page, StaffBooking.fromJson);

  Future<StaffBooking> booking(int id) => _one('bookings/$id', StaffBooking.fromJson);

  /// Customers with an account are told when the status changes.
  Future<void> updateBooking(int id, {required String status, required String customerNote}) => _api.put(
    'staff/bookings/$id',
    data: {'status': status, 'customer_note': customerNote.trim().isEmpty ? null : customerNote.trim()},
  );

  Future<Paginated<StaffTicket>> tickets({String? status, int page = 1}) =>
      _list('tickets', status, page, StaffTicket.fromJson);

  Future<StaffTicket> ticket(int id) => _one('tickets/$id', StaffTicket.fromJson);

  Future<void> updateTicket(int id, String status) => _api.put('staff/tickets/$id', data: {'status': status});

  Future<void> replyToTicket(int id, String body, {required bool internal}) =>
      _api.post('staff/tickets/$id/replies', data: {'body': body.trim(), 'is_internal': internal});

  Future<Paginated<StaffContent>> content(ContentType type, {String? status, int page = 1}) =>
      _list(type.name, status, page, StaffContent.fromJson);

  Future<StaffContent> contentItem(ContentType type, int id) => _one('${type.name}/$id', StaffContent.fromJson);

  Future<void> setPublished(ContentType type, int id, bool published) =>
      _api.put('staff/${type.name}/$id', data: {'status': published ? 'published' : 'draft'});

  Future<Paginated<T>> _list<T>(String path, String? status, int page, T Function(Json) parse) async =>
      Paginated.fromJson(await _api.get('staff/$path', query: {'status': status, 'page': page}), parse);

  Future<T> _one<T>(String path, T Function(Json) parse) async => parse(asMap((await _api.get('staff/$path'))['data']));
}

final staffRepositoryProvider = Provider<StaffRepository>((ref) => StaffRepository(ref.watch(apiClientProvider)));

final staffOverviewProvider = FutureProvider.autoDispose<StaffOverview>((ref) {
  ref.watch(authTokenProvider);
  return ref.watch(staffRepositoryProvider).overview();
});

/// Lists are kept per status filter; null shows everything.
abstract class _StaffListNotifier<T> extends PaginatedNotifier<T> {
  @override
  Future<PaginatedState<T>> build() {
    // Reset when the signed-in account changes.
    ref.watch(authTokenProvider);
    return super.build();
  }

  StaffRepository get repository => ref.read(staffRepositoryProvider);
}

class StaffEnquiriesNotifier extends _StaffListNotifier<StaffEnquiry> {
  StaffEnquiriesNotifier(this.status);
  final String? status;

  @override
  Future<Paginated<StaffEnquiry>> fetchPage(int page) => repository.enquiries(status: status, page: page);
}

final staffEnquiriesProvider = AsyncNotifierProvider.autoDispose
    .family<StaffEnquiriesNotifier, PaginatedState<StaffEnquiry>, String?>(StaffEnquiriesNotifier.new);

class StaffBookingsNotifier extends _StaffListNotifier<StaffBooking> {
  StaffBookingsNotifier(this.status);
  final String? status;

  @override
  Future<Paginated<StaffBooking>> fetchPage(int page) => repository.bookings(status: status, page: page);
}

final staffBookingsProvider = AsyncNotifierProvider.autoDispose
    .family<StaffBookingsNotifier, PaginatedState<StaffBooking>, String?>(StaffBookingsNotifier.new);

class StaffTicketsNotifier extends _StaffListNotifier<StaffTicket> {
  StaffTicketsNotifier(this.status);
  final String? status;

  @override
  Future<Paginated<StaffTicket>> fetchPage(int page) => repository.tickets(status: status, page: page);
}

final staffTicketsProvider = AsyncNotifierProvider.autoDispose
    .family<StaffTicketsNotifier, PaginatedState<StaffTicket>, String?>(StaffTicketsNotifier.new);

typedef ContentQuery = ({ContentType type, String? status});

class StaffContentNotifier extends _StaffListNotifier<StaffContent> {
  StaffContentNotifier(this.query);
  final ContentQuery query;

  @override
  Future<Paginated<StaffContent>> fetchPage(int page) =>
      repository.content(query.type, status: query.status, page: page);
}

final staffContentProvider = AsyncNotifierProvider.autoDispose
    .family<StaffContentNotifier, PaginatedState<StaffContent>, ContentQuery>(StaffContentNotifier.new);

final staffEnquiryProvider = FutureProvider.autoDispose.family<StaffEnquiry, int>((ref, id) {
  ref.watch(authTokenProvider);
  return ref.watch(staffRepositoryProvider).enquiry(id);
});

final staffBookingProvider = FutureProvider.autoDispose.family<StaffBooking, int>((ref, id) {
  ref.watch(authTokenProvider);
  return ref.watch(staffRepositoryProvider).booking(id);
});

final staffTicketProvider = FutureProvider.autoDispose.family<StaffTicket, int>((ref, id) {
  ref.watch(authTokenProvider);
  return ref.watch(staffRepositoryProvider).ticket(id);
});

typedef ContentKey = ({ContentType type, int id});

final staffContentItemProvider = FutureProvider.autoDispose.family<StaffContent, ContentKey>((ref, key) {
  ref.watch(authTokenProvider);
  return ref.watch(staffRepositoryProvider).contentItem(key.type, key.id);
});

/// After a change or an alert: reload the counts and any list or item on screen.
void refreshStaffLists(WidgetRef ref) {
  ref
    ..invalidate(staffOverviewProvider)
    ..invalidate(staffEnquiriesProvider)
    ..invalidate(staffBookingsProvider)
    ..invalidate(staffTicketsProvider)
    ..invalidate(staffContentProvider)
    ..invalidate(staffEnquiryProvider)
    ..invalidate(staffBookingProvider)
    ..invalidate(staffTicketProvider)
    ..invalidate(staffContentItemProvider);
}
