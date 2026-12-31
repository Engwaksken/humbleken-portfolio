<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\Project;
use App\Models\Service;
use App\Support\PageContent;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PublicMediaController extends Controller
{
    public function branding(string $key): StreamedResponse
    {
        abort_unless(in_array($key, Settings::BRANDING_FILES, true), 404);

        $path = Settings::get($key);
        abort_unless(is_string($path) && $path !== '' && Storage::disk('public')->exists($path), 404);

        return $this->inlineFile($path);
    }

    public function sample(string $type, int $record): StreamedResponse
    {
        $model = match ($type) {
            'project' => Project::query()->published()->findOrFail($record),
            'service' => Service::query()->where('is_active', true)->findOrFail($record),
            default => abort(404),
        };

        $path = $model->sample_image;
        abort_unless(is_string($path) && $path !== '' && Storage::disk('public')->exists($path), 404);

        return $this->inlineFile($path);
    }

    /**
     * Featured image of a published article. Drafts and scheduled articles stay private.
     */
    public function article(int $record): StreamedResponse
    {
        $path = Article::query()->published()->findOrFail($record)->featured_image;
        abort_unless(is_string($path) && $path !== '' && Storage::disk('public')->exists($path), 404);

        return $this->inlineFile($path);
    }

    public function page(string $file): StreamedResponse|BinaryFileResponse
    {
        $path = PageContent::MEDIA_DIRECTORY.'/'.$file;
        abort_unless(PageContent::isMediaPath($path) && Storage::disk('public')->exists($path), 404);

        if (preg_match('/\.(mp4|webm)$/', $path)) {
            // Safari only plays video from a server that can send part of a file (range requests).
            return response()->file(Storage::disk('public')->path($path), [
                'Content-Type' => str_ends_with($path, '.webm') ? 'video/webm' : 'video/mp4',
                'Cache-Control' => 'public, max-age=3600',
            ]);
        }

        return $this->inlineFile($path);
    }

    /**
     * Form previews in the admin panel, including images of drafts. Staff who manage content only.
     */
    public function adminPreview(Request $request, string $path): StreamedResponse
    {
        abort_unless((bool) $request->user()?->canManageContent(), 403);
        abort_unless(Storage::disk('public')->exists($path), 404);

        $response = $this->inlineFile($path);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    private function inlineFile(string $path): StreamedResponse
    {
        $disk = Storage::disk('public');

        return $disk->response($path, basename($path), [
            'Content-Type' => $disk->mimeType($path) ?: 'application/octet-stream',
            'Cache-Control' => 'public, max-age=3600',
        ], 'inline');
    }
}
