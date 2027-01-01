<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Services\HtmlSanitizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PageController extends Controller
{
    public function __construct(private HtmlSanitizer $htmlSanitizer) {}

    public function index(Request $request): View
    {
        $filters = [
            'q' => trim($request->string('q')->toString()),
            'status' => $request->string('status')->toString(),
        ];
        $pages = Page::query()
            ->when($filters['q'] !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('title', 'like', "%{$filters['q']}%")
                ->orWhere('slug', 'like', "%{$filters['q']}%")))
            ->when($filters['status'] === 'active', fn ($q) => $q->where('is_active', true))
            ->when($filters['status'] === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderBy('title')->paginate(20)->withQueryString();

        return view('admin.pages.index', compact('pages', 'filters'));
    }

    public function toggle(Page $page): RedirectResponse
    {
        if ($page->isCore() && $page->is_active) {
            return back()->withErrors(['page' => 'Core pages (About, Privacy, Terms) cannot be deactivated.']);
        }
        $page->update(['is_active' => ! $page->is_active]);

        return back()->with('success', $page->is_active ? 'Page activated.' : 'Page deactivated.');
    }

    public function duplicate(Page $page): RedirectResponse
    {
        $copy = $page->replicate();
        $copy->title = $page->title.' (Copy)';
        $copy->slug = $this->uniqueSlug($copy->title);
        $copy->is_active = false;
        $copy->save();

        return back()->with('success', 'Page duplicated as inactive copy.');
    }

    public function create(): View
    {
        return view('admin.pages.form', [
            'page' => new Page(['is_active' => true, 'template' => 'default']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $data['slug'] = $this->uniqueSlug($data['title']);

        Page::query()->create($data);

        return redirect()->route('admin.pages.index')->with('success', 'Page created.');
    }

    public function edit(Page $page): View
    {
        return view('admin.pages.form', compact('page'));
    }

    public function update(Request $request, Page $page): RedirectResponse
    {
        $data = $this->validated($request, $page);
        if ($page->isCore()) {
            $data['is_active'] = true; // slug + active state are wired to fixed routes
        } elseif ($request->filled('slug')) {
            $data['slug'] = Str::slug($request->string('slug')->toString());
        }

        $page->update($data);

        return redirect()->route('admin.pages.index')->with('success', 'Page updated.');
    }

    public function destroy(Page $page): RedirectResponse
    {
        if ($page->isCore()) {
            return back()->withErrors(['page' => 'Core pages (About, Privacy, Terms) cannot be deleted.']);
        }
        $page->delete();

        return redirect()->route('admin.pages.index')->with('success', 'Page deleted.');
    }

    private function validated(Request $request, ?Page $page = null): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', Rule::unique('pages', 'slug')->ignore($page?->id)],
            'content' => ['required', 'string'],
            'template' => ['nullable', 'string', 'max:50'],
            'meta_title' => ['nullable', 'string', 'max:255'],
            'meta_description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        return [
            'title' => $data['title'],
            'content' => $this->htmlSanitizer->sanitize($data['content']),
            'template' => $data['template'] ?? 'default',
            'meta_title' => $data['meta_title'] ?? null,
            'meta_description' => $data['meta_description'] ?? null,
            'is_active' => $request->boolean('is_active', true),
        ];
    }

    private function uniqueSlug(string $title): string
    {
        $base = Str::slug($title);
        $slug = $base;
        $i = 1;

        while (Page::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
