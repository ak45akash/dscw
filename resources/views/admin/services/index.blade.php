<x-layouts.admin title="Services" breadcrumb="Services">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-graphite-500">Manage service catalog shown on the public website and booking form.</p>
        <x-button href="{{ route('admin.services.create') }}">Add Service</x-button>
    </div>

    <form method="GET" class="mb-4 flex flex-wrap items-end gap-3">
        <div>
            <x-label for="q">Search</x-label>
            <x-input name="q" id="q" :value="$filters['q'] ?? ''" placeholder="Service name" />
        </div>
        <div>
            <x-label for="category">Category</x-label>
            <select name="category" id="category" class="form-input">
                <option value="">All categories</option>
                @foreach($categories as $category)
                    <option value="{{ $category->id }}" @selected(($filters['category'] ?? '') == $category->id)>{{ $category->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <x-label for="status">Status</x-label>
            <select name="status" id="status" class="form-input">
                <option value="">All</option>
                <option value="active" @selected(($filters['status'] ?? '') === 'active')>Active</option>
                <option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>Inactive</option>
            </select>
        </div>
        <label class="flex items-center gap-2 pb-2 text-sm">
            <input type="checkbox" name="featured" value="1" @checked(!empty($filters['featured']))> Featured only
        </label>
        <x-button type="submit" variant="secondary">Filter</x-button>
        <a href="{{ route('admin.services.index') }}" class="pb-2 text-sm text-blue-600 hover:underline">Reset</a>
    </form>

    <form method="POST" action="{{ route('admin.services.bulk') }}" id="bulk-form">
        @csrf
        <div class="mb-3 flex flex-wrap items-center gap-3 text-sm">
            <span class="text-graphite-500">Selected:</span>
            <button type="submit" name="action" value="activate" class="text-blue-600 hover:underline">Activate</button>
            <button type="submit" name="action" value="deactivate" class="text-blue-600 hover:underline">Deactivate</button>
        </div>
    </form>

    <x-card class="overflow-hidden p-0">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-graphite-200 text-sm dark:divide-graphite-800">
                <thead class="bg-graphite-50 dark:bg-graphite-900/50">
                    <tr>
                        <th class="px-4 py-3"></th>
                        <th class="px-4 py-3 text-left font-semibold">Order</th>
                        <th class="px-4 py-3 text-left font-semibold">Service</th>
                        <th class="px-4 py-3 text-left font-semibold">Category</th>
                        <th class="px-4 py-3 text-left font-semibold">Price</th>
                        <th class="px-4 py-3 text-left font-semibold">Duration / Slots</th>
                        <th class="px-4 py-3 text-left font-semibold">Advance / Discount</th>
                        <th class="px-4 py-3 text-left font-semibold">Status</th>
                        <th class="px-4 py-3 text-right font-semibold">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-graphite-100 dark:divide-graphite-800">
                    @forelse($services as $service)
                        <tr>
                            <td class="px-4 py-3"><input type="checkbox" name="service_ids[]" value="{{ $service->id }}" form="bulk-form"></td>
                            <td class="px-4 py-3">{{ $service->display_order }}</td>
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-3">
                                    <img src="{{ $service->imageUrl() }}" alt="" class="h-12 w-16 shrink-0 rounded object-cover">
                                    <div>
                                        <div class="font-medium">{{ $service->name }}</div>
                                        @if($service->is_featured)<x-badge color="blue">Featured</x-badge>@endif
                                        <div class="text-xs text-graphite-500">{{ $service->bookings_count }} booking(s)</div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-3">{{ $service->category?->name ?? '—' }}</td>
                            <td class="px-4 py-3">
                                {{ $service->formattedPrice() }}
                                @if($service->hasDiscount())<div class="text-xs text-graphite-500 line-through">{{ $service->formattedOriginalPrice() }}</div>@endif
                            </td>
                            <td class="px-4 py-3">{{ $service->formattedDuration() }}<div class="text-xs text-graphite-500">{{ $service->effectiveSlotCapacity() }} slot(s) per batch</div></td>
                            <td class="px-4 py-3">
                                @if($service->advance_type === 'percent'){{ rtrim(rtrim(number_format((float) $service->advance_value, 2), '0'), '.') }}% advance
                                @elseif($service->advance_type === 'fixed')₹{{ number_format((float) $service->advance_value, 0) }} advance
                                @else Full online @endif
                                @if($service->hasDiscount())
                                    <div class="text-xs text-graphite-500">{{ $service->discount_type === 'percent' ? rtrim(rtrim(number_format((float) $service->discount_value, 2), '0'), '.').'% off' : '₹'.number_format((float) $service->discount_value, 0).' off' }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-3"><x-badge :color="$service->is_active ? 'green' : 'gray'">{{ $service->is_active ? 'Active' : 'Inactive' }}</x-badge></td>
                            <td class="px-4 py-3 text-right">
                                <div class="flex flex-wrap justify-end" style="gap: 0.25rem 0.75rem">
                                    @if($service->is_active)
                                        <a href="{{ route('services.show', $service->slug) }}" target="_blank" rel="noopener" class="text-blue-600 hover:underline">View</a>
                                    @endif
                                    <a href="{{ route('admin.services.edit', $service) }}" class="text-blue-600 hover:underline">Edit</a>
                                    <form method="POST" action="{{ route('admin.services.duplicate', $service) }}" class="inline">@csrf<button type="submit" class="text-blue-600 hover:underline">Duplicate</button></form>
                                    <form method="POST" action="{{ route('admin.services.toggle', $service) }}" class="inline">@csrf @method('PATCH')<input type="hidden" name="field" value="is_active"><button type="submit" class="text-blue-600 hover:underline">{{ $service->is_active ? 'Deactivate' : 'Activate' }}</button></form>
                                    <form method="POST" action="{{ route('admin.services.toggle', $service) }}" class="inline">@csrf @method('PATCH')<input type="hidden" name="field" value="is_featured"><button type="submit" class="text-blue-600 hover:underline">{{ $service->is_featured ? 'Unfeature' : 'Feature' }}</button></form>
                                    <form method="POST" action="{{ route('admin.services.destroy', $service) }}" class="inline" onsubmit="return confirm('Delete this service?')">@csrf @method('DELETE')<button type="submit" class="text-red-600 hover:underline">Delete</button></form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="px-4 py-8 text-center text-graphite-500">No services found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($services->hasPages())
            <div class="border-t border-graphite-200 p-4 dark:border-graphite-800">{{ $services->links() }}</div>
        @endif
    </x-card>
</x-layouts.admin>
