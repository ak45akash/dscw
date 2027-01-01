<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Faq;
use App\Services\HtmlSanitizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FaqController extends Controller
{
    public function __construct(private HtmlSanitizer $htmlSanitizer) {}

    public function index(Request $request): View
    {
        $filters = [
            'q' => trim($request->string('q')->toString()),
            'category' => $request->string('category')->toString(),
            'status' => $request->string('status')->toString(),
        ];
        $faqs = Faq::query()
            ->when($filters['q'] !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('question', 'like', "%{$filters['q']}%")
                ->orWhere('answer', 'like', "%{$filters['q']}%")))
            ->when($filters['category'] !== '', fn ($q) => $q->where('category', $filters['category']))
            ->when($filters['status'] === 'active', fn ($q) => $q->where('is_active', true))
            ->when($filters['status'] === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderBy('display_order')->orderBy('id')->paginate(30)->withQueryString();
        $categories = Faq::query()->whereNotNull('category')->distinct()->orderBy('category')->pluck('category');

        return view('admin.faqs.index', compact('faqs', 'filters', 'categories'));
    }

    public function toggle(Faq $faq): RedirectResponse
    {
        $faq->update(['is_active' => ! $faq->is_active]);

        return back()->with('success', $faq->is_active ? 'FAQ activated.' : 'FAQ deactivated.');
    }

    public function duplicate(Faq $faq): RedirectResponse
    {
        $copy = $faq->replicate();
        $copy->question = $faq->question.' (Copy)';
        $copy->is_active = false;
        $copy->save();

        return back()->with('success', 'FAQ duplicated as inactive copy.');
    }

    public function create(): View
    {
        return view('admin.faqs.form', [
            'faq' => new Faq(['is_active' => true, 'display_order' => 0]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Faq::query()->create($this->validated($request));

        return redirect()->route('admin.faqs.index')->with('success', 'FAQ created.');
    }

    public function edit(Faq $faq): View
    {
        return view('admin.faqs.form', compact('faq'));
    }

    public function update(Request $request, Faq $faq): RedirectResponse
    {
        $faq->update($this->validated($request));

        return redirect()->route('admin.faqs.index')->with('success', 'FAQ updated.');
    }

    public function destroy(Faq $faq): RedirectResponse
    {
        $faq->delete();

        return redirect()->route('admin.faqs.index')->with('success', 'FAQ deleted.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'question' => ['required', 'string', 'max:500'],
            'answer' => ['required', 'string'],
            'category' => ['nullable', 'string', 'max:100'],
            'display_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        return [
            ...$data,
            'answer' => $this->htmlSanitizer->sanitize($data['answer']),
            'category' => $data['category'] ?? null,
            'display_order' => (int) ($data['display_order'] ?? 0),
            'is_active' => $request->boolean('is_active', true),
        ];
    }
}
