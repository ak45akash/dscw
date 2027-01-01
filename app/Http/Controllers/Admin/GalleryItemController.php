<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GalleryItem;
use App\Services\ServiceImageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

class GalleryItemController extends Controller
{
    public function __construct(private ServiceImageService $images) {}

    public function index(Request $request): View
    {
        $filters = [
            'q' => trim($request->string('q')->toString()),
            'category' => $request->string('category')->toString(),
            'status' => $request->string('status')->toString(),
            'featured' => $request->boolean('featured'),
        ];
        $items = GalleryItem::query()
            ->when($filters['q'] !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('title', 'like', "%{$filters['q']}%")
                ->orWhere('service', 'like', "%{$filters['q']}%")
                ->orWhere('description', 'like', "%{$filters['q']}%")))
            ->when($filters['category'] !== '', fn ($q) => $q->where('category', $filters['category']))
            ->when($filters['status'] === 'active', fn ($q) => $q->where('is_active', true))
            ->when($filters['status'] === 'inactive', fn ($q) => $q->where('is_active', false))
            ->when($filters['featured'], fn ($q) => $q->where('is_featured', true))
            ->orderBy('display_order')->orderBy('id')->paginate(20)->withQueryString();
        $categories = GalleryItem::query()->whereNotNull('category')->distinct()->orderBy('category')->pluck('category');

        return view('admin.gallery-items.index', compact('items', 'filters', 'categories'));
    }

    public function toggle(Request $request, GalleryItem $galleryItem): RedirectResponse
    {
        $field = $request->validate(['field' => ['required', 'in:is_active,is_featured']])['field'];
        $galleryItem->update([$field => ! $galleryItem->{$field}]);

        return back()->with('success', $field === 'is_active'
            ? ($galleryItem->is_active ? 'Gallery item visible.' : 'Gallery item hidden.')
            : ($galleryItem->is_featured ? 'Gallery item marked featured.' : 'Gallery item removed from featured.'));
    }

    public function duplicate(GalleryItem $galleryItem): RedirectResponse
    {
        $copy = $galleryItem->replicate();
        $copy->title = $galleryItem->title.' (Copy)';
        $copy->is_active = false;
        $copy->is_featured = false;
        $copy->save(); // shares image paths; deleting copy must not remove files still used

        return back()->with('success', 'Gallery item duplicated as inactive copy.');
    }

    public function create(): View
    {
        return view('admin.gallery-items.form', [
            'item' => new GalleryItem(['is_active' => true, 'display_order' => 0]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $data['before_image'] = $this->storeImage($request, 'before_image');
        $data['after_image'] = $this->storeImage($request, 'after_image');

        GalleryItem::query()->create($data);

        return redirect()->route('admin.gallery-items.index')->with('success', 'Gallery item created.');
    }

    public function edit(GalleryItem $galleryItem): View
    {
        return view('admin.gallery-items.form', ['item' => $galleryItem]);
    }

    public function update(Request $request, GalleryItem $galleryItem): RedirectResponse
    {
        $data = $this->validated($request);
        $data['before_image'] = $this->resolveImage($request, 'before_image', $galleryItem->before_image);
        $data['after_image'] = $this->resolveImage($request, 'after_image', $galleryItem->after_image);
        $galleryItem->update($data);

        return redirect()->route('admin.gallery-items.index')->with('success', 'Gallery item updated.');
    }

    public function destroy(GalleryItem $galleryItem): RedirectResponse
    {
        foreach (['before_image', 'after_image'] as $field) {
            $path = $galleryItem->{$field};
            if ($path && ! GalleryItem::query()->whereKeyNot($galleryItem->id)->where($field, $path)->exists()) {
                $this->images->delete($path);
            }
        }
        $galleryItem->delete();

        return redirect()->route('admin.gallery-items.index')->with('success', 'Gallery item deleted.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'service' => ['nullable', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:100'],
            'image_alt' => ['nullable', 'string', 'max:255'],
            'before_image' => ['nullable', 'image', 'mimes:jpeg,jpg,png,gif,webp', 'max:10240'],
            'after_image' => ['nullable', 'image', 'mimes:jpeg,jpg,png,gif,webp', 'max:10240'],
            'remove_before_image' => ['sometimes', 'boolean'],
            'remove_after_image' => ['sometimes', 'boolean'],
            'display_order' => ['nullable', 'integer', 'min:0'],
            'is_featured' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        unset(
            $data['before_image'],
            $data['after_image'],
            $data['remove_before_image'],
            $data['remove_after_image'],
        );

        return [
            ...$data,
            'display_order' => (int) ($data['display_order'] ?? 0),
            'is_featured' => $request->boolean('is_featured'),
            'is_active' => $request->boolean('is_active', true),
        ];
    }

    private function storeImage(Request $request, string $field): ?string
    {
        if (! $request->hasFile($field)) {
            return null;
        }

        try {
            return $this->images->store($request->file($field), 'gallery');
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        }
    }

    private function resolveImage(Request $request, string $field, ?string $current): ?string
    {
        if ($request->boolean('remove_'.$field) && ! $request->hasFile($field)) {
            $this->images->delete($current);

            return null;
        }

        if (! $request->hasFile($field)) {
            return $current;
        }

        try {
            $path = $this->images->store($request->file($field), 'gallery');
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        }

        $this->images->delete($current);

        return $path;
    }
}
