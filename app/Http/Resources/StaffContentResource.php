<?php

namespace App\Http\Resources;

use App\Enums\PublicationStatus;
use App\Models\Article;
use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An article or project as editors see it, whether or not it is published.
 *
 * @mixin Article|Project
 */
class StaffContentResource extends JsonResource
{
    private bool $detailed = false;

    public function detailed(): static
    {
        $this->detailed = true;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $isLive = $this->isPublished();

        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'title' => $this->title,
            'summary' => $this->resource instanceof Article ? $this->excerpt : $this->summary,
            'status' => $this->status->value,
            // Published with a future date is not on the website yet.
            'status_label' => $this->status === PublicationStatus::Published && ! $isLive ? 'Scheduled' : $this->status->getLabel(),
            'is_live' => $isLive,
            'published_at' => $this->published_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            $this->mergeWhen($this->detailed, fn (): array => ['body_markdown' => (string) $this->body]),
        ];
    }
}
