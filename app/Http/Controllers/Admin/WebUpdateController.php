<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\WebUpdate;
use App\Support\UploadValidation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class WebUpdateController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validatePayload($request);
        $imagePath = $this->storeUploadedImage($request);
        $isPublished = $request->boolean('is_published', true);

        $webUpdate = WebUpdate::create([
            'version' => $this->nullableTrim($validated['version'] ?? null),
            'title' => trim($validated['title']),
            'summary' => $this->nullableTrim($validated['summary'] ?? null),
            'features' => $this->normalizeFeatures($validated['features']),
            'image_path' => $imagePath,
            'target_audience' => WebUpdate::normalizeTargetAudience($validated['target_audience']),
            'show_popup' => $request->boolean('show_popup', true),
            'is_published' => $isPublished,
            'published_at' => $isPublished ? now() : null,
            'created_by_admin_id' => $request->user('admin')?->id,
        ]);

        return back()->with(
            'success',
            "Pemberitahuan update web \"{$webUpdate->title}\" berhasil ditambahkan."
        );
    }

    public function update(Request $request, WebUpdate $webUpdate): RedirectResponse
    {
        $validated = $this->validatePayload($request);
        $imagePath = $webUpdate->image_path;

        if ($request->hasFile('image')) {
            $this->deleteStoredImage($imagePath);
            $imagePath = $this->storeUploadedImage($request);
        } elseif ($request->boolean('remove_image')) {
            $this->deleteStoredImage($imagePath);
            $imagePath = null;
        }

        $isPublished = $request->boolean('is_published', $webUpdate->is_published);

        $webUpdate->update([
            'version' => $this->nullableTrim($validated['version'] ?? null),
            'title' => trim($validated['title']),
            'summary' => $this->nullableTrim($validated['summary'] ?? null),
            'features' => $this->normalizeFeatures($validated['features']),
            'image_path' => $imagePath,
            'target_audience' => WebUpdate::normalizeTargetAudience($validated['target_audience']),
            'show_popup' => $request->boolean('show_popup', $webUpdate->show_popup),
            'is_published' => $isPublished,
            'published_at' => $isPublished ? ($webUpdate->published_at ?? now()) : $webUpdate->published_at,
        ]);

        return back()->with(
            'success',
            "Pemberitahuan update web \"{$webUpdate->title}\" berhasil diperbarui."
        );
    }

    public function togglePublish(WebUpdate $webUpdate): RedirectResponse
    {
        $nextState = ! $webUpdate->is_published;

        $webUpdate->update([
            'is_published' => $nextState,
            'published_at' => $nextState ? ($webUpdate->published_at ?? now()) : $webUpdate->published_at,
        ]);

        return back()->with(
            'success',
            $nextState
                ? "Pemberitahuan \"{$webUpdate->title}\" sekarang tayang ke penerima target."
                : "Pemberitahuan \"{$webUpdate->title}\" dipindahkan ke draf."
        );
    }

    public function destroy(WebUpdate $webUpdate): RedirectResponse
    {
        $title = $webUpdate->title;
        $this->deleteStoredImage($webUpdate->image_path);
        $webUpdate->delete();

        return back()->with('success', "Pemberitahuan update web \"{$title}\" berhasil dihapus.");
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePayload(Request $request): array
    {
        if (is_string($request->input('features'))) {
            $decoded = json_decode((string) $request->input('features'), true);
            $request->merge(['features' => is_array($decoded) ? $decoded : []]);
        }

        return $request->validate([
            'version' => ['nullable', 'string', 'max:50'],
            'title' => ['required', 'string', 'max:150'],
            'summary' => ['nullable', 'string', 'max:500'],
            'target_audience' => ['required', 'string', Rule::in(WebUpdate::TARGET_AUDIENCES)],
            'show_popup' => ['nullable', 'boolean'],
            'is_published' => ['nullable', 'boolean'],
            'remove_image' => ['nullable', 'boolean'],
            'features' => ['required', 'array', 'min:1', 'max:20'],
            'features.*.category' => ['required', 'string', Rule::in(WebUpdate::FEATURE_CATEGORIES)],
            'features.*.title' => ['required', 'string', 'max:120'],
            'features.*.description' => ['nullable', 'string', 'max:1000'],
            'image' => UploadValidation::imageRules(3072, nullable: true),
        ], array_merge(
            [
                'title.required' => 'Judul pemberitahuan update wajib diisi.',
                'target_audience.required' => 'Pilih target penerima pemberitahuan.',
                'features.required' => 'Tambahkan minimal 1 poin penjelasan fitur.',
                'features.min' => 'Tambahkan minimal 1 poin penjelasan fitur.',
                'features.*.title.required' => 'Judul setiap poin fitur wajib diisi.',
            ],
            UploadValidation::messages('image', 3)
        ));
    }

    /**
     * @param  array<int, array<string, mixed>>  $features
     * @return array<int, array{category: string, title: string, description: string}>
     */
    private function normalizeFeatures(array $features): array
    {
        $normalized = [];

        foreach ($features as $item) {
            $title = trim((string) ($item['title'] ?? ''));
            if ($title === '') {
                continue;
            }

            $category = strtolower(trim((string) ($item['category'] ?? WebUpdate::CATEGORY_NEW)));
            $normalized[] = [
                'category' => in_array($category, WebUpdate::FEATURE_CATEGORIES, true)
                    ? $category
                    : WebUpdate::CATEGORY_NEW,
                'title' => $title,
                'description' => trim((string) ($item['description'] ?? '')),
            ];
        }

        return $normalized;
    }

    private function storeUploadedImage(Request $request): ?string
    {
        $file = $request->file('image');
        if (! $file || ! $file->isValid()) {
            return null;
        }

        $filename = $file->hashName();
        $path = 'web-updates/'.$filename;
        Storage::disk('public')->put($path, (string) file_get_contents($file->getPathname()));

        return $path;
    }

    private function deleteStoredImage(?string $path): void
    {
        if (! $path) {
            return;
        }

        if (Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }
    }

    private function nullableTrim(?string $value): ?string
    {
        $trimmed = trim((string) $value);

        return $trimmed !== '' ? $trimmed : null;
    }
}
