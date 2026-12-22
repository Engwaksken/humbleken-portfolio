import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../../../core/api/api_exception.dart';
import '../../../core/router/routes.dart';
import '../../../core/utils/format.dart';
import '../../../core/widgets/layout.dart';
import '../../../core/widgets/state_views.dart';
import '../../tickets/presentation/ticket_detail_screen.dart';
import '../data/staff_models.dart';
import '../data/staff_repository.dart';
import 'staff_widgets.dart';

class StaffTicketsScreen extends ConsumerWidget {
  const StaffTicketsScreen({super.key, this.status});

  final String? status;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final provider = staffTicketsProvider(status);
    return StaffListScaffold(
      title: 'Support tickets',
      route: Routes.staffTickets,
      status: status,
      statuses: ticketStatuses,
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
      emptyMessage: 'No support tickets yet.',
      itemBuilder: (item) => StaffListTile(
        title: item.ticket.subject,
        subtitle:
            '#${item.ticket.id}, ${item.customerName}, ${formatDateTime(item.ticket.lastActivityAt ?? item.ticket.createdAt)}',
        status: item.ticket.status.name,
        statusLabel: item.ticket.statusLabel,
        route: '${Routes.staffTickets}/${item.ticket.id}',
      ),
    );
  }
}

class StaffTicketScreen extends ConsumerWidget {
  const StaffTicketScreen({super.key, required this.id});

  final int id;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final item = ref.watch(staffTicketProvider(id));
    final current = item.value?.ticket;

    return Scaffold(
      appBar: AppBar(
        title: Text('Ticket #$id'),
        actions: [
          if (current != null)
            PopupMenuButton<StatusOption>(
              tooltip: 'Change status',
              icon: const Icon(Icons.more_vert),
              onSelected: (option) => runStaffAction(
                context,
                ref,
                (staff) => staff.updateTicket(id, option.value),
                success: 'Ticket marked as ${option.label.toLowerCase()}.',
              ),
              itemBuilder: (_) => [
                for (final option in ticketStatuses)
                  CheckedPopupMenuItem(
                    value: option,
                    checked: current.status.name == option.value,
                    enabled: current.status.name != option.value,
                    child: Text(option.label),
                  ),
              ],
            ),
        ],
      ),
      body: switch (item) {
        AsyncValue(:final value?) => _Thread(item: value),
        AsyncValue(:final error?) => ErrorView(error: error, onRetry: () => ref.invalidate(staffTicketProvider(id))),
        _ => const LoadingView(label: 'Loading ticket'),
      },
    );
  }
}

class _Thread extends ConsumerWidget {
  const _Thread({required this.item});

  final StaffTicket item;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final theme = Theme.of(context);
    final ticket = item.ticket;
    return Column(
      children: [
        Expanded(
          child: RefreshIndicator(
            onRefresh: () async {
              ref.invalidate(staffTicketProvider(ticket.id));
              try {
                await ref.read(staffTicketProvider(ticket.id).future);
              } catch (_) {}
            },
            child: ListView(
              physics: const AlwaysScrollableScrollPhysics(),
              padding: const EdgeInsets.fromLTRB(16, 16, 16, 24),
              children: [
                ContentWidth(
                  maxWidth: 760,
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      SectionHeading(title: ticket.subject, level: 1),
                      const SizedBox(height: 8),
                      Wrap(
                        spacing: 12,
                        runSpacing: 6,
                        crossAxisAlignment: WrapCrossAlignment.center,
                        children: [
                          StaffStatusPill(status: ticket.status.name, label: ticket.statusLabel),
                          Text('${item.customerName}, ${item.customerEmail}', style: theme.textTheme.bodySmall),
                        ],
                      ),
                      const SizedBox(height: 20),
                      for (final reply in ticket.replies) ...[
                        ReplyBubble(reply: reply, staffView: true),
                        const SizedBox(height: 12),
                      ],
                      if (ticket.replies.any((reply) => reply.attachments.isNotEmpty))
                        Text('Attachments can be opened in the admin panel.', style: theme.textTheme.bodySmall),
                    ],
                  ),
                ),
              ],
            ),
          ),
        ),
        ContentWidth(
          maxWidth: 760,
          child: _Composer(ticketId: ticket.id, isClosed: ticket.isClosed),
        ),
      ],
    );
  }
}

class _Composer extends ConsumerStatefulWidget {
  const _Composer({required this.ticketId, required this.isClosed});

  final int ticketId;
  final bool isClosed;

  @override
  ConsumerState<_Composer> createState() => _ComposerState();
}

class _ComposerState extends ConsumerState<_Composer> {
  final _controller = TextEditingController();
  bool _internal = false;
  bool _busy = false;
  String? _error;

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  Future<void> _send() async {
    final length = _controller.text.trim().length;
    if (length < 2 || length > 10000) {
      setState(() => _error = length < 2 ? 'Write at least 2 characters.' : 'Use at most 10,000 characters.');
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    // No snackbar here: it would cover this composer, and the new message
    // appears in the thread anyway.
    try {
      await ref.read(staffRepositoryProvider).replyToTicket(widget.ticketId, _controller.text, internal: _internal);
      if (!mounted) return;
      _controller.clear();
      // The next message is a normal reply again.
      _internal = false;
      refreshStaffLists(ref);
    } catch (error) {
      if (mounted) _error = ApiException.messageOf(error);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    return Material(
      // The colour of the note bubble, so it is clear who will read the message.
      color: _internal ? scheme.tertiaryContainer : scheme.surfaceContainer,
      child: SafeArea(
        top: false,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 4, 8, 12),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              SwitchListTile(
                dense: true,
                contentPadding: const EdgeInsets.only(right: 8),
                title: const Text('Internal note'),
                subtitle: Text(
                  _internal
                      ? 'The customer will not see this'
                      : widget.isClosed
                      ? 'Off: replying reopens this closed ticket'
                      : 'Off: the customer gets this reply',
                ),
                value: _internal,
                onChanged: _busy ? null : (on) => setState(() => _internal = on),
              ),
              Row(
                crossAxisAlignment: CrossAxisAlignment.end,
                children: [
                  Expanded(
                    child: TextField(
                      controller: _controller,
                      enabled: !_busy,
                      minLines: 1,
                      maxLines: 5,
                      keyboardType: TextInputType.multiline,
                      textInputAction: TextInputAction.newline,
                      onChanged: (_) {
                        if (_error != null) setState(() => _error = null);
                      },
                      decoration: InputDecoration(
                        labelText: _internal ? 'Write a note' : 'Write a reply',
                        errorText: _error,
                        errorMaxLines: 3,
                      ),
                    ),
                  ),
                  const SizedBox(width: 4),
                  IconButton.filled(
                    onPressed: _busy ? null : _send,
                    tooltip: _internal ? 'Add note' : 'Send reply',
                    icon: _busy
                        ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2))
                        : Icon(_internal ? Icons.note_add_outlined : Icons.send),
                  ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }
}
