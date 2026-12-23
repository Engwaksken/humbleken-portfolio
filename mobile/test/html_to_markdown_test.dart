import 'package:flutter_test/flutter_test.dart';
import 'package:humbleken_portfolio/core/utils/html_to_markdown.dart';

void main() {
  test('indented HTML becomes clean Markdown without code blocks', () {
    const html = '''
<article class="privacy-policy">

  <section>
    <h2>1. Introduction</h2>
    <p>
      Run by <strong>HumbleKen</strong>, visit
      <a href="https://www.humbleken.com">
        https://www.humbleken.com
      </a>.
    </p>

    <h3>1.1 Steps</h3>
    <ol>
      <li>
        <strong>Open:</strong>
        the app.
      </li>
      <li>Sign in.</li>
    </ol>
  </section>

</article>''';

    expect(
      htmlToMarkdown(html),
      '## 1. Introduction\n\n'
      'Run by **HumbleKen**, visit [https://www.humbleken.com](https://www.humbleken.com).\n\n'
      '### 1.1 Steps\n\n'
      '1. **Open:** the app.\n'
      '2. Sign in.',
    );
  });

  test('Markdown keeps its layout', () {
    const markdown = '## Title\n\nSome text.\n\n- One\n- Two\n\n1. First\n2. Second';
    expect(htmlToMarkdown(markdown), markdown);
    expect(htmlToMarkdown('## Title\n\n<strong>Bold</strong> text'), '## Title\n\n**Bold** text');
  });
}
