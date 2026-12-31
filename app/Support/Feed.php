<?php

namespace App\Support;

use App\Models\Article;
use App\Models\Project;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Published articles and projects in one list, newest first, for the Explore page and the app.
 */
class Feed
{
    public const TYPES = ['article', 'project'];

    public const PER_PAGE = 10;

    /** Most saved items looked up at once. */
    private const MAX_KEYS = 100;

    /** Validation rules for the filters both the page and the API accept. */
    public const RULES = [
        'type' => ['nullable', 'in:article,project'],
        'q' => ['nullable', 'string', 'max:100'],
        // Saved items, such as "article-3,project-7". They are kept on the visitor's own device.
        'items' => ['nullable', 'string', 'max:2000'],
    ];

    /**
     * @param  array{type?: ?string, q?: ?string, items?: ?string}  $filters
     * @return LengthAwarePaginator<int, array{type: string, key: string, model: Article|Project}>
     */
    public static function paginate(array $filters = []): LengthAwarePaginator
    {
        $search = trim($filters['q'] ?? '');
        $type = $filters['type'] ?? null;
        $ids = filled($filters['items'] ?? null) ? static::parseKeys($filters['items']) : null;

        $rows = collect(['article' => Article::query(), 'project' => Project::query()])
            ->when($type, fn ($queries) => $queries->only($type))
            ->map(fn (Builder $query, string $name) => $query
                ->published()
                ->when($search !== '', fn (Builder $query) => $query->search($search))
                ->when($ids !== null, fn (Builder $query) => $query->whereKey($ids[$name]))
                ->selectRaw("'{$name}' as type, id, published_at")
                ->toBase())
            ->reduce(fn ($union, $query) => $union ? $union->unionAll($query) : $query);

        $page = DB::query()->fromSub($rows, 'feed')
            ->orderByDesc('published_at')
            ->orderBy('type')
            ->orderByDesc('id')
            ->paginate(static::PER_PAGE)
            ->withQueryString();

        $idsOf = fn (string $name) => $page->getCollection()->where('type', $name)->pluck('id');
        $models = [
            'article' => Article::query()->with(['category', 'tags'])->findMany($idsOf('article'))->keyBy('id'),
            'project' => Project::query()->findMany($idsOf('project'))->keyBy('id'),
        ];

        return $page->setCollection($page->getCollection()
            ->filter(fn (object $row): bool => $models[$row->type]->has($row->id))
            ->map(fn (object $row): array => [
                'type' => $row->type,
                'key' => $row->type.'-'.$row->id,
                'model' => $models[$row->type][$row->id],
            ])
            ->values());
    }

    /**
     * @return array{article: list<int>, project: list<int>}
     */
    private static function parseKeys(string $keys): array
    {
        $ids = ['article' => [], 'project' => []];

        foreach (array_slice(explode(',', $keys), 0, static::MAX_KEYS) as $key) {
            if (preg_match('/^(article|project)-(\d{1,10})$/', trim($key), $match)) {
                $ids[$match[1]][] = (int) $match[2];
            }
        }

        return $ids;
    }
}
