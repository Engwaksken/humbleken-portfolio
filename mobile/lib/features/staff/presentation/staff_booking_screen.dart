import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../../../core/utils/format.dart';
import '../../../core/widgets/form_widgets.dart';
import '../../../core/widgets/layout.dart';
import '../data/staff_models.dart';
import '../data/staff_repository.dart';
import 'staff_widgets.dart';

class StaffBookingScreen extends ConsumerWidget {
  const StaffBookingScreen({super.key, required this.id});

  final int id;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final provider = staffBookingProvider(id);
    return StaffDetailScaffold(
      title: 'Appointment request',
      value: ref.watch(provider),
      onRefresh: () async {
        ref.invalidate(provider);
        try {
          await ref.read(provider.future);
        } catch (_) {}
      },
      builder: (booking) => [
        ContactCard(name: booking.name, email: booking.email, phone: booking.phone),
        const SizedBox(height: 16),
        SurfaceCard(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              DetailRow('Preferred time', formatDateTime(booking.preferredAt)),
              if (booking.service != null) DetailRow('Service', booking.service!),
              if (booking.message != null) DetailRow('Message', booking.message!),
              DetailRow('Reference', booking.reference),
              if (booking.createdAt != null) DetailRow('Received', formatDateTime(booking.createdAt)),
            ],
          ),
        ),
        const SizedBox(height: 24),
        // Starts over with the saved values whenever they change on the server.
        _BookingForm(key: ValueKey((booking.status, booking.customerNote)), booking: booking),
      ],
    );
  }
}

/// Saved together, because the customer is told about the new status and should
/// find the note already there.
class _BookingForm extends ConsumerStatefulWidget {
  const _BookingForm({super.key, required this.booking});

  final StaffBooking booking;

  @override
  ConsumerState<_BookingForm> createState() => _BookingFormState();
}

class _BookingFormState extends ConsumerState<_BookingForm> {
  late String _status = widget.booking.status;
  late final _note = TextEditingController(text: widget.booking.customerNote);
  bool _saving = false;

  @override
  void dispose() {
    _note.dispose();
    super.dispose();
  }

  Future<void> _save() async {
    setState(() => _saving = true);
    await runStaffAction(
      context,
      ref,
      (staff) => staff.updateBooking(widget.booking.id, status: _status, customerNote: _note.text),
      success: 'Appointment request updated.',
    );
    if (mounted) setState(() => _saving = false);
  }

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        const SectionHeading(
          title: 'Update',
          subtitle:
              'Customers with an account are told when the status changes. Others see it when they track the request.',
        ),
        const SizedBox(height: 10),
        Wrap(
          spacing: 8,
          runSpacing: 4,
          children: [
            for (final option in bookingStatuses)
              ChoiceChip(
                label: Text(option.label),
                selected: _status == option.value,
                onSelected: _saving ? null : (_) => setState(() => _status = option.value),
              ),
          ],
        ),
        const SizedBox(height: 16),
        TextField(
          controller: _note,
          enabled: !_saving,
          minLines: 3,
          maxLines: 6,
          maxLength: 1000,
          decoration: const InputDecoration(
            labelText: 'Note to the customer',
            helperText: 'For example, the confirmed time or a meeting link.',
            helperMaxLines: 2,
            alignLabelWithHint: true,
          ),
        ),
        const SizedBox(height: 12),
        SubmitButton(label: 'Save', busy: _saving, onPressed: _save),
      ],
    );
  }
}
