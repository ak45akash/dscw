<x-layouts.admin title="Service Add-ons" breadcrumb="Services / Add-ons">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-graphite-500">Optional extras customers can add while booking a service.</p>
        <x-button href="{{ route('admin.service-addons.create') }}">Add add-on</x-button>
    </div>
    <form method="GET" class="mb-4 flex flex-wrap items-end gap-3">
        <div><x-label for="q">Search</x-label><x-input name="q" id="q" :value="$filters['q'] ?? ''" placeholder="Add-on name" /></div>
        <div>
            <x-label for="status">Status</x-label>
            <select name="status" id="status" class="form-input">
                <option value="">All</option>
                <option value="active" @selected(($filters['status'] ?? '') === 'active')>Active</option>
                <option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>Inactive</option>
            </select>
        </div>
        <x-button type="submit" variant="secondary">Filter</x-button>
        <a href="{{ route('admin.service-addons.index') }}" class="pb-2 text-sm text-blue-600 hover:underline">Reset</a>
    </form>
    <x-card class="overflow-hidden p-0">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-graphite-200 text-sm dark:divide-graphite-800">
                <thead class="bg-graphite-50 dark:bg-graphite-900/50">
                    <tr>
                        <th class="px-4 py-3 text-left font-semibold">Order</th>
                        <th class="px-4 py-3 text-left font-semibold">Name</th>
                        <th class="px-4 py-3 text-left font-semibold">Price</th>
                        <th class="px-4 py-3 text-left font-semibold">Extra time</th>
                        <th class="px-4 py-3 text-left font-semibold">Services</th>
                        <th class="px-4 py-3 text-left font-semibold">Status</th>
                        <th class="px-4 py-3 text-right font-semibold">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-graphite-100 dark:divide-graphite-800">
                    @forelse($addons as $addon)
                        <tr>
                            <td class="px-4 py-3">{{ $addon->display_order }}</td>
                            <td class="px-4 py-3 font-medium">{{ $addon->name }}<div class="text-xs font-normal text-graphite-500">{{ $addon->booking_lines_count }} booking(s)</div></td>
                            <td class="px-4 py-3">{{ $addon->formattedPrice() }}</td>
                            <td class="px-4 py-3">{{ $addon->formattedDuration() }}</td>
                            <td class="px-4 py-3">{{ $addon->services->isEmpty() ? '—' : $addon->services->pluck('name')->join(', ') }}</td>
                            <td class="px-4 py-3"><x-badge :color="$addon->is_active ? 'green' : 'gray'">{{ $addon->is_active ? 'Active' : 'Inactive' }}</x-badge></td>
                            <td class="px-4 py-3 text-right">
                                <div class="flex flex-wrap justify-end" style="gap: 0.25rem 0.75rem">
                                    @if($addon->is_active && $addon->services->isNotEmpty())<a href="{{ route('booking.index') }}" target="_blank" rel="noopener" class="text-blue-600 hover:underline">View</a>@endif
                                    <a href="{{ route('admin.service-addons.edit', $addon) }}" class="text-blue-600 hover:underline">Edit</a>
                                    <form method="POST" action="{{ route('admin.service-addons.duplicate', $addon) }}" class="inline">@csrf<button type="submit" class="text-blue-600 hover:underline">Duplicate</button></form>
                                    <form method="POST" action="{{ route('admin.service-addons.toggle', $addon) }}" class="inline">@csrf @method('PATCH')<button type="submit" class="text-blue-600 hover:underline">{{ $addon->is_active ? 'Deactivate' : 'Activate' }}</button></form>
                                    <form method="POST" action="{{ route('admin.service-addons.destroy', $addon) }}" class="inline" onsubmit="return confirm('Delete this add-on?')">@csrf @method('DELETE')<button type="submit" class="text-red-600 hover:underline">Delete</button></form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-4 py-8 text-center text-graphite-500">No add-ons found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($addons->hasPages())
            <div class="border-t border-graphite-200 px-4 py-3 dark:border-graphite-800">{{ $addons->links() }}</div>
        @endif
    </x-card>
</x-layouts.admin>
