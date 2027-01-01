<x-layouts.admin title="Gallery" breadcrumb="Content / Gallery">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-graphite-500">Before-and-after gallery items for the public gallery page.</p>
        <x-button href="{{ route('admin.gallery-items.create') }}">Add Gallery Item</x-button>
    </div>
    <form method="GET" class="mb-4 flex flex-wrap items-end gap-3">
        <div><x-label for="q">Search</x-label><x-input name="q" id="q" :value="$filters['q']" placeholder="Title or service" /></div>
        <div><x-label for="category">Category</x-label>
            <select name="category" id="category" class="form-input"><option value="">All categories</option>
            @foreach($categories as $category)<option value="{{ $category }}" @selected($filters['category'] === $category)>{{ $category }}</option>@endforeach
            </select></div>

        <div><x-label for="status">Status</x-label>
            <select name="status" id="status" class="form-input">
                <option value="">All</option>
                <option value="active" @selected($filters['status'] === 'active')>Active</option>
                <option value="inactive" @selected($filters['status'] === 'inactive')>Inactive</option>
            </select></div>
        <label class="flex items-center gap-2 pb-2 text-sm"><input type="checkbox" name="featured" value="1" @checked($filters['featured'])> Featured only</label>
        <x-button type="submit" variant="secondary">Filter</x-button>
        <a href="{{ route('admin.gallery-items.index') }}" class="pb-2 text-sm text-blue-600 hover:underline">Reset</a>
    </form>
    <x-card class="overflow-hidden p-0"><div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-graphite-200 text-sm dark:divide-graphite-800">
            <thead class="bg-graphite-50 dark:bg-graphite-900/50"><tr>
                <th class="px-4 py-3 text-left font-semibold">Order</th>
                <th class="px-4 py-3 text-left font-semibold">Item</th>
                <th class="px-4 py-3 text-left font-semibold">Category</th>
                <th class="px-4 py-3 text-left font-semibold">Status</th>
                <th class="px-4 py-3 text-right font-semibold">Actions</th>
            </tr></thead>
            <tbody class="divide-y divide-graphite-100 dark:divide-graphite-800">
            @forelse($items as $item)
                <tr>
                    <td class="px-4 py-3">{{ $item->display_order }}</td>
                    <td class="px-4 py-3"><div class="flex items-center gap-3">
                        @if($item->afterImageUrl())<img src="{{ $item->afterImageUrl() }}" alt="{{ $item->image_alt ?: $item->title }}" class="h-12 w-16 shrink-0 rounded object-cover">@endif
                        <div><div class="font-medium">{{ Str::limit($item->title, 80) }}</div>
                        @if($item->is_featured)<x-badge color="blue">Featured</x-badge>@endif
                        <div class="text-xs text-graphite-500">{{ $item->service }}</div></div>
                    </div></td>
                    <td class="px-4 py-3">{{ $item->category ?: '—' }}</td>
                    <td class="px-4 py-3"><x-badge :color="$item->is_active ? 'green' : 'gray'">{{ $item->is_active ? 'Active' : 'Inactive' }}</x-badge></td>
                    <td class="px-4 py-3 text-right"><div class="flex flex-wrap justify-end" style="gap:.25rem .75rem">
                        <a href="{{ route('gallery.index') }}" target="_blank" rel="noopener" class="text-blue-600 hover:underline">View</a>
                        <a href="{{ route('admin.gallery-items.edit', $item) }}" class="text-blue-600 hover:underline">Edit</a>
                        <form method="POST" action="{{ route('admin.gallery-items.duplicate', $item) }}" class="inline">@csrf<button class="text-blue-600 hover:underline">Duplicate</button></form>
                        <form method="POST" action="{{ route('admin.gallery-items.toggle', $item) }}" class="inline">@csrf @method('PATCH')<input type="hidden" name="field" value="is_active"><button class="text-blue-600 hover:underline">{{ $item->is_active ? 'Hide' : 'Show' }}</button></form>
                        <form method="POST" action="{{ route('admin.gallery-items.toggle', $item) }}" class="inline">@csrf @method('PATCH')<input type="hidden" name="field" value="is_featured"><button class="text-blue-600 hover:underline">{{ $item->is_featured ? 'Unfeature' : 'Feature' }}</button></form>
                        <form method="POST" action="{{ route('admin.gallery-items.destroy', $item) }}" class="inline" onsubmit="return confirm('Delete this gallery item?')">@csrf @method('DELETE')<button class="text-red-600 hover:underline">Delete</button></form>
                    </div></td>
                </tr>
            @empty
                <tr><td colspan="5" class="px-4 py-8 text-center text-graphite-500">No gallery items found.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        @if($items->hasPages())<div class="border-t border-graphite-200 p-4 dark:border-graphite-800">{{ $items->links() }}</div>@endif
    </x-card>
</x-layouts.admin>
