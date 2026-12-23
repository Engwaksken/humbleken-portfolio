import 'package:flutter_markdown_plus/flutter_markdown_plus.dart';
import 'package:material_ui/material_ui.dart';

import '../utils/links.dart';

/// Markdown body whose links open outside the app.
class MarkdownView extends StatelessWidget {
  const MarkdownView({super.key, required this.data});

  final String data;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    // flutter_markdown_plus still reads the theme from the old Material library. Flutter marks
    // the bridge as deprecated because it is temporary: remove it once the package has moved.
    // ignore: deprecated_member_use
    return MaterialUiCompatibilityBridge(
      child: MarkdownBody(
        data: data,
        // Anything not set here comes from the bridged app theme.
        styleSheet: MarkdownStyleSheet(
          p: theme.textTheme.bodyLarge,
          a: TextStyle(color: theme.colorScheme.primary, fontWeight: FontWeight.w600),
          // Space above headings, so each section stands apart from the one before.
          h2Padding: const EdgeInsets.only(top: 20),
          h3Padding: const EdgeInsets.only(top: 12),
          code: theme.textTheme.bodyMedium?.copyWith(
            fontFamily: 'monospace',
            backgroundColor: theme.colorScheme.surfaceContainerHighest,
          ),
          codeblockDecoration: BoxDecoration(
            color: theme.colorScheme.surfaceContainerHighest,
            borderRadius: BorderRadius.circular(8),
          ),
        ),
        onTapLink: (text, href, title) {
          if (href != null) openExternalUrl(context, href);
        },
      ),
    );
  }
}
