<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Testimonial;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TestimonialController extends Controller
{
    public function index(Request $request): View
    {
        $filters = [
            'q' => trim($request->string('q')->toString()),
            'status' => $request->string('status')->toString(),
            'rating' => $request->string('rating')->toString(),
            'featured' => $request->boolean('featured'),
        ];
        $testimonials = Testimonial::query()
            ->when($filters['q'] !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$filters['q']}%")
                ->orWhere('review', 'like', "%{$filters['q']}%")
                ->orWhere('service', 'like', "%{$filters['q']}%")))
            ->when($filters['status'] === 'active', fn ($q) => $q->where('is_active', true))
            ->when($filters['status'] === 'inactive', fn ($q) => $q->where('is_active', false))
            ->when($filters['rating'] !== '', fn ($q) => $q->where('rating', (int) $filters['rating']))
            ->when($filters['featured'], fn ($q) => $q->where('is_featured', true))
            ->orderBy('display_order')->orderBy('id')->paginate(20)->withQueryString();

        return view('admin.testimonials.index', compact('testimonials', 'filters'));
    }

    public function toggle(Request $request, Testimonial $testimonial): RedirectResponse
    {
        $field = $request->validate(['field' => ['required', 'in:is_active,is_featured']])['field'];
        $testimonial->update([$field => ! $testimonial->{$field}]);

        return back()->with('success', $field === 'is_active'
            ? ($testimonial->is_active ? 'Review approved and visible.' : 'Review hidden.')
            : ($testimonial->is_featured ? 'Review marked featured.' : 'Review removed from featured.'));
    }

    public function duplicate(Testimonial $testimonial): RedirectResponse
    {
        $copy = $testimonial->replicate();
        $copy->name = $testimonial->name.' (Copy)';
        $copy->is_active = false;
        $copy->is_featured = false;
        $copy->save();

        return back()->with('success', 'Testimonial duplicated as inactive copy.');
    }

    public function create(): View
    {
        return view('admin.testimonials.form', [
            'testimonial' => new Testimonial(['is_active' => true, 'rating' => 5, 'display_order' => 0]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Testimonial::query()->create($this->validated($request));

        return redirect()->route('admin.testimonials.index')->with('success', 'Testimonial created.');
    }

    public function edit(Testimonial $testimonial): View
    {
        return view('admin.testimonials.form', compact('testimonial'));
    }

    public function update(Request $request, Testimonial $testimonial): RedirectResponse
    {
        $testimonial->update($this->validated($request));

        return redirect()->route('admin.testimonials.index')->with('success', 'Testimonial updated.');
    }

    public function destroy(Testimonial $testimonial): RedirectResponse
    {
        $testimonial->delete();

        return redirect()->route('admin.testimonials.index')->with('success', 'Testimonial deleted.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'review' => ['required', 'string'],
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'service' => ['nullable', 'string', 'max:255'],
            'display_order' => ['nullable', 'integer', 'min:0'],
            'is_featured' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        return [
            ...$data,
            'display_order' => (int) ($data['display_order'] ?? 0),
            'is_featured' => $request->boolean('is_featured'),
            'is_active' => $request->boolean('is_active', true),
        ];
    }
}
