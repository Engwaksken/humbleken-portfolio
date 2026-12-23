import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../../core/config/app_config.dart';
import '../../../core/router/routes.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/utils/links.dart';
import '../../../core/widgets/layout.dart';
import '../../site/data/site_repository.dart';

/// First WhatsApp message, naming the service or article the person was looking at.
String enquiryMessage([String? topic]) =>
    'Hello ${AppConfig.appName}, I would like to ask about ${topic ?? 'your services'}.';

void openWhatsApp(BuildContext context, String number, {String? topic}) =>
    openExternal(context, whatsappUri(number, message: enquiryMessage(topic)));

/// Direct ways to reach me, near the top of the home screen. Shows only the contact details set in
/// the website admin, and falls back to the enquiry form.
class DirectContactCard extends ConsumerWidget {
  const DirectContactCard({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final theme = Theme.of(context);
    final contact = ref.watch(siteConfigProvider.select((s) => s.contact));
    final whatsapp = contact.whatsapp;
    final phone = contact.phone;
    void openForm() => context.push(Routes.contact);

    final compact = OutlinedButton.styleFrom(padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 12));
    final secondary = [
      if (phone != null)
        OutlinedButton.icon(
          style: compact,
          onPressed: () => openExternal(context, telUri(phone)),
          icon: const Icon(Icons.call_outlined, size: 20),
          label: const Text('Call me'),
        ),
      if (whatsapp != null)
        OutlinedButton.icon(
          style: compact,
          onPressed: openForm,
          icon: const Icon(Icons.mail_outline_rounded, size: 20),
          label: const Text('Message'),
        ),
    ];

    return SurfaceCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Semantics(header: true, child: Text('Talk to me directly', style: theme.textTheme.titleLarge)),
          const SizedBox(height: 4),
          Text('Tell me what you need and I will suggest the next step.', style: theme.textTheme.bodyMedium),
          if (contact.businessHours != null) ...[
            const SizedBox(height: 10),
            Row(
              children: [
                ExcludeSemantics(child: Icon(Icons.schedule, size: 18, color: theme.colorScheme.primary)),
                const SizedBox(width: 8),
                Expanded(
                  child: Text(
                    contact.businessHours!,
                    semanticsLabel: 'Business hours: ${contact.businessHours!}',
                    style: theme.textTheme.labelLarge?.copyWith(color: theme.colorScheme.onSurface),
                  ),
                ),
              ],
            ),
          ],
          const SizedBox(height: 16),
          if (whatsapp != null)
            FilledButton.icon(
              onPressed: () => openWhatsApp(context, whatsapp),
              icon: const Icon(Icons.chat_rounded, size: 20),
              label: const Text('Chat on WhatsApp'),
            )
          else
            FilledButton.icon(
              onPressed: openForm,
              icon: const Icon(Icons.mail_outline_rounded, size: 20),
              label: const Text('Send a message'),
            ),
          if (secondary.isNotEmpty) ...[
            const SizedBox(height: 12),
            // Side by side, or stacked when the person uses large text.
            if (MediaQuery.textScalerOf(context).scale(1) > 1.2)
              for (final button in secondary) Padding(padding: const EdgeInsets.only(bottom: 8), child: button)
            else
              Row(
                children: [
                  for (final (i, button) in secondary.indexed) ...[
                    if (i > 0) const SizedBox(width: 12),
                    Expanded(child: button),
                  ],
                ],
              ),
          ],
          const SizedBox(height: 4),
          Center(
            child: SectionLink(label: 'See how I work', onPressed: () => context.push(Routes.approach)),
          ),
        ],
      ),
    );
  }
}

/// Closing prompt that turns a reader into an enquiry: book, or chat on WhatsApp.
class HelpCard extends ConsumerWidget {
  const HelpCard({super.key, this.title, this.text, this.topic});

  final String? title;
  final String? text;

  /// What the person was reading; named in the WhatsApp message.
  final String? topic;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final theme = Theme.of(context);
    final whatsapp = ref.watch(siteConfigProvider.select((s) => s.contact.whatsapp));
    return Container(
      decoration: BoxDecoration(
        gradient: BrandTokens.of(context).heroGradient,
        borderRadius: BorderRadius.circular(24),
      ),
      padding: const EdgeInsets.all(24),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          const Align(
            alignment: Alignment.centerLeft,
            child: IconBadge(icon: Icons.support_agent_rounded, onDark: true),
          ),
          const SizedBox(height: 16),
          if (title != null)
            Semantics(
              header: true,
              child: Text(title!, style: theme.textTheme.headlineSmall?.copyWith(color: Colors.white)),
            ),
          if (text != null) ...[
            const SizedBox(height: 8),
            Text(text!, style: theme.textTheme.bodyLarge?.copyWith(color: Colors.white.withValues(alpha: 0.85))),
          ],
          const SizedBox(height: 20),
          FilledButton(
            style: onBrandFilledStyle(context),
            onPressed: () => context.push(Routes.booking),
            child: const Text('Book a consultation'),
          ),
          const SizedBox(height: 12),
          if (whatsapp != null)
            OutlinedButton.icon(
              style: onBrandOutlinedStyle(context),
              onPressed: () => openWhatsApp(context, whatsapp, topic: topic),
              icon: const Icon(Icons.chat_rounded, size: 20),
              label: const Text('Chat on WhatsApp'),
            )
          else
            OutlinedButton(
              style: onBrandOutlinedStyle(context),
              onPressed: () => context.push(Routes.contact),
              child: const Text('Contact me'),
            ),
        ],
      ),
    );
  }
}

/// Stays at the bottom of a service page, so asking for it is always one tap away.
class ServiceActionBar extends ConsumerWidget {
  const ServiceActionBar({super.key, required this.serviceId, required this.serviceName});

  final int serviceId;
  final String serviceName;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final scheme = Theme.of(context).colorScheme;
    final contact = ref.watch(siteConfigProvider.select((s) => s.contact));
    return Material(
      color: scheme.surfaceContainerLowest,
      shape: Border(top: BorderSide(color: scheme.outlineVariant)),
      child: SafeArea(
        top: false,
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: kPagePadding, vertical: 12),
          child: ContentWidth(
            // Without this the bar would grow to fill the screen.
            heightFactor: 1,
            child: Row(
              children: [
                Expanded(
                  child: FilledButton(
                    onPressed: () => context.push(Routes.bookingFor(serviceId)),
                    child: const Text('Request this service', textAlign: TextAlign.center),
                  ),
                ),
                if (contact.whatsapp != null) ...[
                  const SizedBox(width: 10),
                  IconButton.outlined(
                    tooltip: 'Ask about this on WhatsApp',
                    constraints: const BoxConstraints(minWidth: 52, minHeight: 52),
                    color: scheme.primary,
                    onPressed: () => openWhatsApp(context, contact.whatsapp!, topic: serviceName),
                    icon: const Icon(Icons.chat_rounded),
                  ),
                ],
                if (contact.phone != null) ...[
                  const SizedBox(width: 10),
                  IconButton.outlined(
                    tooltip: 'Call me',
                    constraints: const BoxConstraints(minWidth: 52, minHeight: 52),
                    color: scheme.primary,
                    onPressed: () => openExternal(context, telUri(contact.phone!)),
                    icon: const Icon(Icons.call_outlined),
                  ),
                ],
              ],
            ),
          ),
        ),
      ),
    );
  }
}
