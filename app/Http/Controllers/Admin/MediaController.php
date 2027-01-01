<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BlogPost;
use App\Models\GalleryItem;
use App\Models\Media;
use App\Models\Page;
use App\Models\Service;
use App\Models\Setting;
use App\Services\AuditLogService;
use App\Services\MediaLibraryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

class MediaController extends Controller
{
    public function __construct(
        private MediaLibraryService $mediaLibrary,
        private AuditLogService $auditLog,
    ) {}

    public function index(Request $request): View
    {
        abort_unless(auth()->user()?->hasPermission('content.manage'), 403);

        $search = trim($request->string('q')->toString());
        $media = Media::query()
            ->when($request->filled('folder'), fn ($q) => $q->where('folder', $request->string('folder')))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('original_name', 'like', "%{$search}%")
                ->orWhere('filename', 'like', "%{$search}%")
                ->orWhere('alt', 'like', "%{$search}%")))
            ->latest()
            ->paginate(24)
            ->withQueryString();
        $media->getCollection()->transform(function (Media $item) {
            $item->usage = $this->usageOf($item);

            return $item;
        });

        return view('admin.media.index', [
            'media' => $media,
            'folders' => Media::query()->distinct()->orderBy('folder')->pluck('folder'),
            'filters' => ['folder' => $request->string('folder')->toString(), 'q' => $search],
            'disk' => $this->mediaLibrary->disk(),
        ]);
    }

    public function create(): View
    {
        abort_unless(auth()->user()?->hasPermission('content.manage'), 403);

        return view('admin.media.form', [
            'item' => new Media(['folder' => 'media']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(auth()->user()?->hasPermission('content.manage'), 403);

        $data = $request->validate([
            'file' => ['required', 'image', 'mimes:jpeg,jpg,png,gif,webp', 'max:10240'],
            'alt' => ['nullable', 'string', 'max:255'],
            'folder' => ['nullable', 'string', 'max:50'],
        ]);

        try {
            $media = $this->mediaLibrary->storeAsMedia(
                $request->file('file'),
                $data['folder'] ?: 'media',
                $data['alt'] ?? null,
                auth()->id(),
            );
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }

        $this->auditLog->log('media', 'uploaded', $media, null, ['path' => $media->path]);

        return redirect()->route('admin.media.index')->with('success', 'Media uploaded.');
    }

    public function edit(Media $medium): View
    {
        abort_unless(auth()->user()?->hasPermission('content.manage'), 403);

        return view('admin.media.form', ['item' => $medium]);
    }

    public function update(Request $request, Media $medium): RedirectResponse
    {
        abort_unless(auth()->user()?->hasPermission('content.manage'), 403);

        $data = $request->validate([
            'alt' => ['nullable', 'string', 'max:255'],
            'folder' => ['nullable', 'string', 'max:50'],
        ]);

        $medium->update([
            'alt' => $data['alt'] ?? '',
            'folder' => $data['folder'] ?: $medium->folder,
        ]);

        return redirect()->route('admin.media.index')->with('success', 'Media updated.');
    }

    /** Where this file is referenced, so in-use media cannot be deleted. @return list<string> */
    private function usageOf(Media $medium): array
    {
        $path = $medium->path;
        $usage = [];
        if (Service::query()->where('image', $path)->exists()) {
            $usage[] = 'service';
        }
        if (BlogPost::query()->where('featured_image', $path)->exists()) {
            $usage[] = 'blog post';
        }
        if (GalleryItem::query()->where('before_image', $path)->orWhere('after_image', $path)->exists()) {
            $usage[] = 'gallery';
        }
        if (Page::query()->where('content', 'like', '%'.$path.'%')->exists()
            || BlogPost::query()->where('content', 'like', '%'.$path.'%')->exists()) {
            $usage[] = 'page/blog content';
        }
        if (Setting::query()->where('value', 'like', '%'.$path.'%')->exists()) {
            $usage[] = 'site settings';
        }

        return $usage;
    }

    public function destroy(Media $medium): RedirectResponse
    {
        abort_unless(auth()->user()?->hasPermission('content.manage'), 403);

        if ($usage = $this->usageOf($medium)) {
            return back()->withErrors(['media' => 'This file is in use ('.implode(', ', $usage).'). Remove it from there before deleting.']);
        }
        $old = ['path' => $medium->path];
        $this->mediaLibrary->deleteMedia($medium);
        $this->auditLog->log('media', 'deleted', null, $old, null);

        return redirect()->route('admin.media.index')->with('success', 'Media deleted.');
    }
}
