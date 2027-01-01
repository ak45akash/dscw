<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Services\AuditLogService;
use App\Services\HtmlSanitizer;
use App\Services\ServiceImageService;
use App\Support\Duration;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

class ServiceController extends Controller
{
    public function __construct(
        private AuditLogService $auditLog,
        private HtmlSanitizer $htmlSanitizer,
        private ServiceImageService $serviceImages,
    ) {}

    public function index(Request $request): View
    {
        $services = Service::query()->with('category')->withCount('bookings')
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', '%'.$request->string('q').'%')
                ->orWhere('short_description', 'like', '%'.$request->string('q').'%')))
            ->when($request->filled('category'), fn ($q) => $q->where('service_category_id', $request->integer('category')))
            ->when($request->input('status') === 'active', fn ($q) => $q->where('is_active', true))
            ->when($request->input('status') === 'inactive', fn ($q) => $q->where('is_active', false))
            ->when($request->boolean('featured'), fn ($q) => $q->where('is_featured', true))
            ->orderBy('display_order')->orderBy('name')
            ->paginate(20)->withQueryString();

        return view('admin.services.index', [
            'services' => $services,
            'categories' => ServiceCategory::query()->orderBy('display_order')->get(),
            'filters' => $request->only(['q', 'category', 'status', 'featured']),
        ]);
    }

    /** Quick activate/deactivate or featured toggle straight from the list. */
    public function toggle(Request $request, Service $service): RedirectResponse
    {
        $field = $request->validate(['field' => ['required', 'in:is_active,is_featured']])['field'];
        $old = $service->toArray();
        $service->update([$field => ! $service->{$field}]);
        $this->auditLog->log('services', 'updated', $service, $old, $service->fresh()->toArray());

        return back()->with('success', $field === 'is_active'
            ? ($service->is_active ? 'Service activated.' : 'Service deactivated.')
            : ($service->is_featured ? 'Service marked featured.' : 'Service removed from featured.'));
    }

    public function duplicate(Service $service): RedirectResponse
    {
        $copy = $service->replicate();
        $copy->name = $service->name.' (Copy)';
        $copy->slug = $this->uniqueSlug($copy->name);
        $copy->is_active = false;
        $copy->is_featured = false;
        $copy->display_order = (int) Service::query()->max('display_order') + 1;
        $copy->save();
        $copy->addons()->sync($service->addons()->pluck('service_addons.id'));
        $this->auditLog->log('services', 'created', $copy, null, $copy->toArray());

        return redirect()->route('admin.services.edit', $copy)
            ->with('success', 'Service duplicated as inactive copy. Review and activate it when ready.');
    }

    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'service_ids' => ['required', 'array', 'min:1'],
            'service_ids.*' => ['integer', 'exists:services,id'],
            'action' => ['required', 'in:activate,deactivate'],
        ]);
        $count = Service::query()->whereIn('id', $data['service_ids'])
            ->update(['is_active' => $data['action'] === 'activate']);

        return back()->with('success', $count.' service(s) '.($data['action'] === 'activate' ? 'activated.' : 'deactivated.'));
    }

    public function create(): View
    {
        return view('admin.services.form', [
            'service' => new Service(['is_active' => true, 'duration_minutes' => 60, 'slot_capacity' => 1, 'price' => 0, 'advance_type' => 'full', 'discount_type' => 'none']),
            'categories' => ServiceCategory::query()->orderBy('display_order')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $data['slug'] = $this->uniqueSlug($data['name']);
        $data['image'] = $this->resolveImage($request);

        $service = Service::query()->create($data);
        $this->auditLog->log('services', 'created', $service, null, $service->toArray());

        return redirect()->route('admin.services.index')->with('success', 'Service created.');
    }

    public function edit(Service $service): View
    {
        return view('admin.services.form', [
            'service' => $service,
            'categories' => ServiceCategory::query()->orderBy('display_order')->get(),
        ]);
    }

    public function update(Request $request, Service $service): RedirectResponse
    {
        $data = $this->validated($request, $service);
        $old = $service->toArray();
        $data['image'] = $this->resolveImage($request, $service);
        $service->update($data);
        $this->auditLog->log('services', 'updated', $service, $old, $service->fresh()->toArray());

        return redirect()->route('admin.services.index')->with('success', 'Service updated.');
    }

    public function destroy(Service $service): RedirectResponse
    {
        if ($service->bookings()->exists()) {
            return back()->withErrors(['service' => 'Cannot delete a service that has bookings. Deactivate it instead.']);
        }

        $old = $service->toArray();
        $imagePath = $service->image;
        $service->delete();
        $this->serviceImages->delete($imagePath);
        $this->auditLog->log('services', 'deleted', null, $old, null);

        return redirect()->route('admin.services.index')->with('success', 'Service deleted.');
    }

    private function validated(Request $request, ?Service $service = null): array
    {
        $data = $request->validate([
            'service_category_id' => ['nullable', 'exists:service_categories,id'],
            'name' => ['required', 'string', 'max:255'],
            'short_description' => ['required', 'string', 'max:500'],
            'description' => ['required', 'string'],
            'price' => ['required', 'numeric', 'min:0'],
            'slot_capacity' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:50'],
            'payment_hold_minutes' => ['nullable', 'integer', 'min:1', 'max:60'],
            'advance_type' => ['sometimes', 'nullable', 'in:full,percent,fixed'],
            'advance_value' => ['nullable', 'numeric', 'min:0'],
            'discount_type' => ['sometimes', 'nullable', 'in:none,percent,fixed'],
            'discount_value' => ['nullable', 'numeric', 'min:0'],
            'duration_days' => ['nullable', 'integer', 'min:0', 'max:14'],
            'duration_hours' => ['nullable', 'integer', 'min:0', 'max:23'],
            'duration_part_minutes' => ['nullable', 'integer', 'min:0', 'max:59'],
            'duration_minutes' => ['nullable', 'integer', 'min:'.Duration::MIN_MINUTES, 'max:'.Duration::MAX_MINUTES],
            'image' => ['nullable', 'image', 'mimes:jpeg,jpg,png,gif,webp', 'max:10240'],
            'remove_image' => ['sometimes', 'boolean'],
            'is_featured' => ['sometimes', 'boolean'],
            'featured_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
            'display_order' => ['nullable', 'integer', 'min:0'],
            'meta_title' => ['nullable', 'string', 'max:255'],
            'meta_description' => ['nullable', 'string', 'max:500'],
        ]) + [
            'is_featured' => $request->boolean('is_featured'),
            'is_active' => $request->boolean('is_active'),
            'display_order' => (int) $request->input('display_order', $service?->display_order ?? 0),
        ];

        // Defaults preserve previous behaviour when fields are absent.
        $data['slot_capacity'] = max(1, min(50, (int) ($data['slot_capacity'] ?? $service?->slot_capacity ?? 1)));
        $data['advance_type'] = $data['advance_type'] ?? Service::ADVANCE_FULL;
        $data['discount_type'] = $data['discount_type'] ?? Service::DISCOUNT_NONE;
        $this->validatePricingRules($data);

        $data['duration_minutes'] = $this->resolveDurationMinutes($request);
        unset(
            $data['duration_days'],
            $data['duration_hours'],
            $data['duration_part_minutes'],
            $data['image'],
            $data['remove_image'],
        );

        $data['short_description'] = trim(strip_tags((string) $data['short_description']));
        $data['description'] = $this->htmlSanitizer->sanitize($data['description']);

        return $data;
    }

    /**
     * Advance/discount rules are per service and fully admin-controlled:
     * advance = full | percent of total | flat ₹; discount = none |
     * percent | flat ₹ off the service price (before coupons).
     */
    private function validatePricingRules(array &$data): void
    {
        if ($data['advance_type'] === Service::ADVANCE_FULL) {
            $data['advance_value'] = null;
        } elseif ($data['advance_type'] === Service::ADVANCE_PERCENT) {
            if (! isset($data['advance_value']) || (float) $data['advance_value'] < 1 || (float) $data['advance_value'] > 100) {
                throw ValidationException::withMessages([
                    'advance_value' => 'Advance percentage must be between 1 and 100.',
                ]);
            }
        } elseif (! isset($data['advance_value']) || (float) $data['advance_value'] < 1) {
            throw ValidationException::withMessages([
                'advance_value' => 'Enter the flat advance amount in ₹ (at least ₹1).',
            ]);
        }

        if ($data['discount_type'] === Service::DISCOUNT_NONE) {
            $data['discount_value'] = null;
        } elseif ($data['discount_type'] === Service::DISCOUNT_PERCENT) {
            if (! isset($data['discount_value']) || (float) $data['discount_value'] < 1 || (float) $data['discount_value'] > 100) {
                throw ValidationException::withMessages([
                    'discount_value' => 'Discount percentage must be between 1 and 100.',
                ]);
            }
        } elseif (! isset($data['discount_value']) || (float) $data['discount_value'] < 1
            || (float) $data['discount_value'] >= (float) $data['price']) {
            throw ValidationException::withMessages([
                'discount_value' => 'Flat discount must be at least ₹1 and less than the service price.',
            ]);
        }
    }

    private function resolveImage(Request $request, ?Service $service = null): ?string
    {
        $current = $service?->image;

        if ($request->boolean('remove_image') && ! $request->hasFile('image')) {
            $this->serviceImages->delete($current);

            return null;
        }

        if (! $request->hasFile('image')) {
            return $current;
        }

        try {
            $path = $this->serviceImages->store($request->file('image'));
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages([
                'image' => $exception->getMessage(),
            ]);
        }

        $this->serviceImages->delete($current);

        return $path;
    }

    private function resolveDurationMinutes(Request $request): int
    {
        if ($request->has(['duration_days', 'duration_hours', 'duration_part_minutes'])) {
            $total = Duration::fromParts(
                (int) $request->input('duration_days', 0),
                (int) $request->input('duration_hours', 0),
                (int) $request->input('duration_part_minutes', 0),
            );
        } else {
            $total = (int) $request->input('duration_minutes', 0);
        }

        if ($total < Duration::MIN_MINUTES || $total > Duration::MAX_MINUTES) {
            throw ValidationException::withMessages([
                'duration_minutes' => 'Duration must be between '.Duration::MIN_MINUTES.' minutes and 14 days.',
            ]);
        }

        return $total;
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name);
        $slug = $base;
        $i = 1;

        while (Service::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
