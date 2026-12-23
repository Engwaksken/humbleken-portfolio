import 'package:html/dom.dart' as html_dom;
import 'package:html/parser.dart' as html_parser;

final _startsWithHtml = RegExp(r'^\s*<[a-zA-Z]');
final _whitespace = RegExp(r'\s+');

/// Turns HTML pasted into the admin panel into Markdown, which is all the app can render.
///
/// In an HTML document line breaks and indentation mean nothing, so they are collapsed: Markdown
/// would show an indented line as code, with its `#` marks. Content that is already Markdown keeps
/// its line breaks, and only inline tags such as `<strong>` are translated.
String htmlToMarkdown(String content) {
  final isHtml = _startsWithHtml.hasMatch(content);

  String render(html_dom.Node node) {
    if (node is html_dom.Text) return isHtml ? node.data.replaceAll(_whitespace, ' ') : node.data;
    if (node is! html_dom.Element) return '';

    final tag = node.localName;
    if (tag == 'script' || tag == 'style') return '';
    if (tag == 'br') return '  \n';
    if (tag == 'hr') return '\n\n---\n\n';
    if (tag == 'ul' || tag == 'ol') {
      final items = node.children.where((child) => child.localName == 'li').toList();
      final lines = [
        for (final (index, item) in items.indexed)
          '${tag == 'ol' ? '${index + 1}.' : '-'} ${_tidy(item.nodes.map(render).join()).replaceAll('\n', '\n   ')}',
      ];
      return '\n\n${lines.join('\n')}\n\n';
    }

    final children = node.nodes.map(render).join();
    final text = children.trim();
    if (text.isEmpty) return children;
    // Markdown marks must touch the words, so spaces inside the tag move outside it.
    String mark(String start, String end) =>
        '${children.startsWith(' ') ? ' ' : ''}$start$text$end${children.endsWith(' ') ? ' ' : ''}';

    return switch (tag) {
      'strong' || 'b' => mark('**', '**'),
      'em' || 'i' => mark('*', '*'),
      'del' || 's' => mark('~~', '~~'),
      // Usually only layout whitespace surrounds a link's text, so it is dropped.
      'a' => node.attributes['href'] == null ? children : '[$text](${node.attributes['href']})',
      'h1' || 'h2' || 'h3' || 'h4' || 'h5' || 'h6' => '\n\n${'#' * int.parse(tag![1])} $text\n\n',
      'p' ||
      'div' ||
      'section' ||
      'article' ||
      'header' ||
      'footer' ||
      'blockquote' => '\n\n${text.replaceAll('  \n ', '  \n')}\n\n',
      _ => children,
    };
  }

  final markdown = html_parser.parseFragment(content).nodes.map(render).join();
  return isHtml ? _tidy(markdown) : markdown;
}

/// Removes blank padding between blocks.
String _tidy(String markdown) =>
    markdown.replaceAll(RegExp(r'^[ \t]+$', multiLine: true), '').replaceAll(RegExp(r'\n{3,}'), '\n\n').trim();
