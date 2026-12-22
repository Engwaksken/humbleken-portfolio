import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../../../core/router/routes.dart';
import '../../../core/utils/format.dart';
import '../data/staff_models.dart';
import '../data/staff_repository.dart';
import 'staff_widgets.dart';

class StaffEnquiriesScreen extends ConsumerWidget {
  const StaffEnquiriesScreen({super.key, this.status});

  final String? status;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final provider = staffEnquiriesProvider(status);
    return StaffListScaffold(
      title: 'Requests',
      siblings: requestLists,
      route: Routes.staffEnquiries,
      status: status,
      statuses: enquiryStatuses,
      value: ref.watch(provider),
      notifier: ref.read(provider.notifier),
      onRefresh: () async {
        ref
          ..invalidate(staffOverviewProvider)
          ..invalidate(provider);
        try {
          await ref.read(provider.future);
        } catch (_) {}
      },
      emptyMessage: 'No enquiries yet.',
      itemBuilder: (enquiry) => StaffListTile(
        title: enquiry.name,
        subtitle: [formatDateTime(enquiry.createdAt), ?enquiry.service].join(', '),
        preview: enquiry.message,
        status: enquiry.status,
        statusLabel: enquiry.statusLabel,
        route: '${Routes.staffEnquiries}/${enquiry.id}',
      ),
    );
  }
}

class StaffBookingsScreen extends ConsumerWidget {
  const StaffBookingsScreen({super.key, this.status});

  final String? status;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final provider = staffBookingsProvider(status);
    return StaffListScaffold(
      title: 'Requests',
      siblings: requestLists,
      route: Routes.staffBookings,
      status: status,
      statuses: bookingStatuses,
      value: ref.watch(provider),
      notifier: ref.read(provider.notifier),
      onRefresh: () async {
        ref
          ..invalidate(staffOverviewProvider)
          ..invalidate(provider);
        try {
          await ref.read(provider.future);
        } catch (_) {}
      },
      emptyMessage: 'No appointment requests yet.',
      itemBuilder: (booking) => StaffListTile(
        title: booking.name,
        subtitle: ['For ${formatDateTime(booking.preferredAt)}', ?booking.service].join(', '),
        preview: booking.message,
        status: booking.status,
        statusLabel: booking.statusLabel,
        route: '${Routes.staffBookings}/${booking.id}',
      ),
    );
  }
}
