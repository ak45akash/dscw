<x-layouts.admin :title="$service->exists ? 'Edit Service' : 'Add Service'" breadcrumb="Services / Form">
    <form
        method="POST"
        action="{{ $service->exists ? route('admin.services.update', $service) : route('admin.services.store') }}"
        class="max-w-4xl space-y-6"
        enctype="multipart/form-data"
    >
        @csrf
        @if($service->exists) @method('PUT') @endif

        <x-card>
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <x-label for="name" required>Name</x-label>
                    <x-input name="name" id="name" :value="old('name', $service->name)" required />
                </div>
                <div>
                    <x-label for="service_category_id">Category</x-label>
                    <select name="service_category_id" id="service_category_id" class="form-input">
                        <option value="">— None —</option>
                        @foreach($categories as $category)
                            <option value="{{ $category->id }}" @selected(old('service_category_id', $service->service_category_id) == $category->id)>{{ $category->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <x-label for="price" required>Price (₹)</x-label>
                    <x-input type="number" step="1" min="0" name="price" id="price" :value="old('price', $service->price)" required />
                </div>
                <div>
                    <x-label for="display_order">Display order</x-label>
                    <x-input type="number" name="display_order" id="display_order" :value="old('display_order', $service->display_order ?? 0)" />
                </div>
                <x-duration-input :total-minutes="old('duration_minutes', $service->duration_minutes ?? 60)" />

                <div>
                    <x-label for="slot_capacity">Slots per time batch</x-label>
                    <select name="slot_capacity" id="slot_capacity" class="form-input">
                        @foreach([1, 2, 3, 4, 5, 6, 8, 10, 15, 20, 25, 30, 40, 50] as $capacityOption)
                            <option value="{{ $capacityOption }}" @selected((int) old('slot_capacity', $service->slot_capacity ?? 1) === $capacityOption)>
                                {{ $capacityOption }} {{ $capacityOption === 1 ? 'booking' : 'bookings' }} at the same time
                            </option>
                        @endforeach
                    </select>
                    <x-form-hint>How many bookings of this service can run at the same time (for example 4 if four workers can do it together). Set separately for every service.</x-form-hint>
                </div>

                <div class="sm:col-span-2">
                    <h3 class="text-lg font-semibold">Discount, advance &amp; slot hold</h3>
                    <x-form-hint>Per-service pricing controls. Discount applies first, then any coupon. Advance is what the customer pays online to confirm the slot; the balance is due at the location.</x-form-hint>
                </div>
                <div>
                    <x-label for="discount_type">Service discount</x-label>
                    <select name="discount_type" id="discount_type" class="form-input">
                        <option value="none" @selected(old('discount_type', $service->discount_type ?? 'none') === 'none')>No discount</option>
                        <option value="percent" @selected(old('discount_type', $service->discount_type ?? 'none') === 'percent')>Percentage (%)</option>
                        <option value="fixed" @selected(old('discount_type', $service->discount_type ?? 'none') === 'fixed')>Flat amount (₹ off)</option>
                    </select>
                </div>
                <div>
                    <x-label for="discount_value">Discount value</x-label>
                    <x-input type="number" step="0.01" min="0" name="discount_value" id="discount_value" :value="old('discount_value', $service->discount_value)" />
                    <x-form-hint>Percentage (1–100) or flat ₹ off, matching the discount type. Leave blank for no discount.</x-form-hint>
                </div>
                <div>
                    <x-label for="advance_type">Advance payment (online)</x-label>
                    <select name="advance_type" id="advance_type" class="form-input">
                        <option value="full" @selected(old('advance_type', $service->advance_type ?? 'full') === 'full')>Full amount online</option>
                        <option value="percent" @selected(old('advance_type', $service->advance_type ?? 'full') === 'percent')>Percentage of total (%)</option>
                        <option value="fixed" @selected(old('advance_type', $service->advance_type ?? 'full') === 'fixed')>Flat amount (₹)</option>
                    </select>
                </div>
                <div>
                    <x-label for="advance_value">Advance value</x-label>
                    <x-input type="number" step="0.01" min="0" name="advance_value" id="advance_value" :value="old('advance_value', $service->advance_value)" />
                    <x-form-hint>Percentage (1–100) or flat ₹ advance, matching the advance type. Balance is paid at the location. Leave blank for full payment.</x-form-hint>
                </div>
                <div>
                    <x-label for="payment_hold_minutes">Payment hold (minutes)</x-label>
                    <x-input type="number" min="1" max="60" name="payment_hold_minutes" id="payment_hold_minutes" :value="old('payment_hold_minutes', $service->payment_hold_minutes)" />
                    <x-form-hint>Optional override: how long an unpaid online booking for this service holds its slot. Leave blank to use the global Booking Rules setting.</x-form-hint>
                </div>

                <div class="sm:col-span-2 space-y-3">
                    <x-label for="image">Service image</x-label>
                    <div class="flex flex-col gap-4 sm:flex-row sm:items-start">
                        <div class="h-36 w-full max-w-xs overflow-hidden rounded-lg border border-graphite-200 bg-graphite-50 dark:border-graphite-700 dark:bg-graphite-800">
                            <img
                                src="{{ $service->imageUrl() }}"
                                alt="{{ $service->name ?: 'Service preview' }}"
                                class="h-full w-full object-cover"
                                id="service-image-preview"
                            >
                        </div>
                        <div class="min-w-0 flex-1 space-y-3">
                            <input
                                type="file"
                                name="image"
                                id="image"
                                accept="image/jpeg,image/png,image/gif,image/webp"
                                class="form-input"
                                onchange="const img = document.getElementById('service-image-preview'); if (this.files?.[0] && img) { img.src = URL.createObjectURL(this.files[0]); }"
                            >
                            @if($service->exists && $service->hasCustomImage())
                                <label class="flex items-center gap-2 text-sm text-graphite-600 dark:text-graphite-300">
                                    <input type="checkbox" name="remove_image" value="1" @checked(old('remove_image'))>
                                    Remove current uploaded image (fallback to default)
                                </label>
                            @endif
                            <x-form-hint>
                                JPEG, PNG, GIF, or WebP up to 10MB. Large photos are automatically resized and converted to WebP for fast loading.
                            </x-form-hint>
                        </div>
                    </div>
                </div>

                <div class="sm:col-span-2">
                    <x-label for="short_description" required>Short description</x-label>
                    <textarea name="short_description" id="short_description" rows="2" class="form-input" required>{{ old('short_description', $service->short_description) }}</textarea>
                    <x-form-hint>Plain-text summary for cards and booking (max 500 characters). Use the full description below for rich content and images.</x-form-hint>
                </div>
                <div class="sm:col-span-2">
                    <x-label for="description" required>Full description</x-label>
                    <x-wysiwyg
                        name="description"
                        id="description"
                        profile="full"
                        :value="old('description', $service->description)"
                        :required="true"
                        :rows="12"
                    />
                </div>
                <div class="flex items-center gap-2">
                    <input type="checkbox" name="is_active" id="is_active" value="1" @checked(old('is_active', $service->is_active))>
                    <x-label for="is_active" class="mb-0">Active</x-label>
                </div>
                <div class="flex items-center gap-2">
                    <input type="checkbox" name="is_featured" id="is_featured" value="1" @checked(old('is_featured', $service->is_featured))>
                    <x-label for="is_featured" class="mb-0">Featured</x-label>
                </div>
                <div>
                    <x-label for="featured_order">Featured order</x-label>
                    <x-input type="number" min="0" name="featured_order" id="featured_order" :value="old('featured_order', $service->featured_order ?? 0)" />
                    <x-form-hint>Featured services appear first on the home page, in this order.</x-form-hint>
                </div>
                <div class="sm:col-span-2">
                    <x-label for="meta_title">SEO title</x-label>
                    <x-input name="meta_title" id="meta_title" :value="old('meta_title', $service->meta_title)" />
                    <x-form-hint>Optional. Shown in search results for this service page.</x-form-hint>
                </div>
                <div class="sm:col-span-2">
                    <x-label for="meta_description">SEO description</x-label>
                    <textarea name="meta_description" id="meta_description" rows="2" class="form-input">{{ old('meta_description', $service->meta_description) }}</textarea>
                </div>
            </div>
        </x-card>

        <div class="flex flex-wrap justify-between gap-3">
            <a href="{{ route('admin.services.index') }}" class="btn-secondary">Cancel</a>
            <x-button type="submit">Save Service</x-button>
        </div>
    </form>

    @if($service->exists)
        <form method="POST" action="{{ route('admin.services.destroy', $service) }}" class="mt-4 max-w-4xl" onsubmit="return confirm('Delete this service?')">
            @csrf
            @method('DELETE')
            <x-button type="submit" variant="secondary" class="text-red-600">Delete Service</x-button>
        </form>
    @endif
</x-layouts.admin>
