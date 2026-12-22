import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../../../core/utils/format.dart';
import '../../../core/widgets/layout.dart';
import '../data/staff_models.dart';
import '../data/staff_repository.dart';
import 'staff_widgets.dart';

class StaffEnquiryScreen extends ConsumerStatefulWidget {
  const StaffEnquiryScreen({super.key, required this.id});

  final int id;

  @override
  ConsumerState<StaffEnquiryScreen> createState() => _StaffEnquiryScreenState();
}

class _StaffEnquiryScreenState extends ConsumerState<StaffEnquiryScreen> {
  bool _saving = false;

  Future<void> _setStatus(StatusOption option) async {
    setState(() => _saving = true);
    await runStaffAction(
      context,
      ref,
      (staff) => staff.updateEnquiry(widget.id, option.value),
      success: 'Marked as ${option.label.toLowerCase()}.',
    );
    if (mounted) setState(() => _saving = false);
  }

  @override
  Widget build(BuildContext context) {
    final provider = staffEnquiryProvider(widget.id);
    return StaffDetailScaffold(
      title: 'Enquiry',
      value: ref.watch(provider),
      onRefresh: () async {
        ref.invalidate(provider);
        try {
          await ref.read(provider.future);
        } catch (_) {}
      },
      builder: (enquiry) => [
        ContactCard(name: enquiry.name, email: enquiry.email, phone: enquiry.phone),
        const SizedBox(height: 16),
        SurfaceCard(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              if (enquiry.createdAt != null) DetailRow('Received', formatDateTime(enquiry.createdAt)),
              if (enquiry.service != null) DetailRow('Service', enquiry.service!),
              DetailRow('Message', enquiry.message),
            ],
          ),
        ),
        const SizedBox(height: 24),
        const SectionHeading(title: 'Status', subtitle: 'Only staff see this.'),
        const SizedBox(height: 10),
        Wrap(
          spacing: 8,
          runSpacing: 4,
          children: [
            for (final option in enquiryStatuses)
              ChoiceChip(
                label: Text(option.label),
                selected: enquiry.status == option.value,
                onSelected: _saving || enquiry.status == option.value ? null : (_) => _setStatus(option),
              ),
          ],
        ),
      ],
    );
  }
}
