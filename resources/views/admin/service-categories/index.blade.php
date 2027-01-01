<x-layouts.admin title="Service Categories" breadcrumb="Services / Categories">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-graphite-500">Categories group services on the website and booking form. Order controls how they appear.</p>
        <x-button href="{{ route('admin.service-categories.create') }}">Add Category</x-button>
    </div>
    <form method="GET" class="mb-4 flex flex-wrap items-end gap-3">
        <div><x-label for="q">Search</x-label><x-input name="q" id="q" :value="$filters['q'] ?? ''" placeholder="Category name" /></div>
        <div>
            <x-label for="status">Status</x-label>
            <select name="status" id="status" class="form-input">
                <option value="">All</option>
                <option value="active" @selected(($filters['status'] ?? '') === 'active')>Active</option>
                <option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>Inactive</option>
            </select>
        </div>
        <x-button type="submit" variant="secondary">Filter</x-button>
        <a href="{{ route('admin.service-categories.index') }}" class="pb-2 text-sm text-blue-600 hover:underline">Reset</a>
    </form>
    <x-card class="overflow-hidden p-0">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-graphite-200 text-sm dark:divide-graphite-800">
                <thead class="bg-graphite-50 dark:bg-graphite-900/50">
                    <tr>
                        <th class="px-4 py-3 text-left font-semibold">Order</th>
                        <th class="px-4 py-3 text-left font-semibold">Name</th>
                        <th class="px-4 py-3 text-left font-semibold">Services</th>
                        <th class="px-4 py-3 text-left font-semibold">Status</th>
                        <th class="px-4 py-3 text-right font-semibold">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-graphite-100 dark:divide-graphite-800">
                    @forelse($categories as $category)
                        <tr>
                            <td class="px-4 py-3">{{ $category->display_order }}</td>
                            <td class="px-4 py-3 font-medium">{{ $category->name }}</td>
                            <td class="px-4 py-3"><a href="{{ route('admin.services.index', ['category' => $category->id]) }}" class="text-blue-600 hover:underline">{{ $category->services_count }}</a></td>
                            <td class="px-4 py-3"><x-badge :color="$category->is_active ? 'green' : 'gray'">{{ $category->is_active ? 'Active' : 'Inactive' }}</x-badge></td>
                            <td class="px-4 py-3 text-right">
                                <div class="flex flex-wrap justify-end" style="gap: 0.25rem 0.75rem">
                                    @if($category->is_active)<a href="{{ route('services.index') }}" target="_blank" rel="noopener" class="text-blue-600 hover:underline">View</a>@endif
                                    <a href="{{ route('admin.service-categories.edit', $category) }}" class="text-blue-600 hover:underline">Edit</a>
                                    <form method="POST" action="{{ route('admin.service-categories.toggle', $category) }}" class="inline">@csrf @method('PATCH')<button type="submit" class="text-blue-600 hover:underline">{{ $category->is_active ? 'Deactivate' : 'Activate' }}</button></form>
                                    <form method="POST" action="{{ route('admin.service-categories.destroy', $category) }}" class="inline" onsubmit="return confirm('Delete this category?')">@csrf @method('DELETE')<button type="submit" class="text-red-600 hover:underline">Delete</button></form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-8 text-center text-graphite-500">No categories found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-card>
</x-layouts.admin>
