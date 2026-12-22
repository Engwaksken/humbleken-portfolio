<?php

namespace App\Http\Controllers\Api\V1\Staff;

use App\Enums\PublicationStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\StaffContentResource;
use App\Models\Article;
use App\Models\Project;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * Articles and projects, drafts included. The app previews and publishes them;
 * writing stays in the admin panel.
 */
class ContentController extends Controller
{
    public function index(Request $request, string $type): AnonymousResourceCollection
    {
        $request->validate(['status' => ['nullable', Rule::enum(PublicationStatus::class)]]);

        return StaffContentResource::collection(
            $this->query($type)
                ->when($request->query('status'), fn ($query, $status) => $query->where('status', $status))
                ->latest('updated_at')->latest('id')
                ->paginate(20)
                ->withQueryString()
        );
    }

    public function show(string $type, int $id): StaffContentResource
    {
        return (new StaffContentResource($this->query($type)->findOrFail($id)))->detailed();
    }

    public function update(Request $request, string $type, int $id): StaffContentResource
    {
        $data = $request->validate(['status' => ['required', Rule::enum(PublicationStatus::class)]]);

        $record = $this->query($type)->findOrFail($id);
        $record->update(['status' => $data['status']]);

        return $this->show($type, $id);
    }

    /**
     * @return Builder<Article>|Builder<Project>
     */
    private function query(string $type): Builder
    {
        return $type === 'articles' ? Article::query() : Project::query();
    }
}
