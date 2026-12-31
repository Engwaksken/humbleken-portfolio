import '../../../core/config/app_config.dart';
import '../../../core/router/routes.dart';
import '../../../core/utils/json.dart';
import '../../articles/data/article_models.dart';
import '../../projects/data/project_models.dart';

/// One article or project in the Explore feed.
sealed class FeedEntry {
  const FeedEntry();

  /// Identifies the item when it is saved, e.g. `article-3`.
  String get key;
  String get title;

  /// Screen in the app, which is also the kind of page on the website.
  String get route;
  Uri get webUrl;

  static FeedEntry? fromJson(Json json) {
    final item = asMap(json['item']);
    return switch (json['type']) {
      'article' => ArticleEntry(ArticleSummary.fromJson(item)),
      'project' => ProjectEntry(ProjectSummary.fromJson(item)),
      _ => null, // A kind this version of the app does not know.
    };
  }
}

class ArticleEntry extends FeedEntry {
  const ArticleEntry(this.article);
  final ArticleSummary article;

  @override
  String get key => 'article-${article.id}';
  @override
  String get title => article.title;
  @override
  String get route => Routes.article(article.slug);
  @override
  Uri get webUrl => Uri.parse('${AppConfig.productionUrl}/articles/${Uri.encodeComponent(article.slug)}');
}

class ProjectEntry extends FeedEntry {
  const ProjectEntry(this.project);
  final ProjectSummary project;

  @override
  String get key => 'project-${project.id}';
  @override
  String get title => project.title;
  @override
  String get route => Routes.project(project.slug);
  @override
  Uri get webUrl => Uri.parse('${AppConfig.productionUrl}/projects/${Uri.encodeComponent(project.slug)}');
}

/// What the Explore screen shows.
enum FeedFilter {
  all('All'),
  article('Articles'),
  project('Projects'),
  saved('Saved');

  const FeedFilter(this.label);
  final String label;

  static FeedFilter parse(String? name) => values.asNameMap()[name] ?? all;
}

typedef FeedQuery = ({FeedFilter filter, String q});
