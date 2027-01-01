<x-layouts.admin title="Pages" breadcrumb="Content / Pages">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-graphite-500">About, Privacy and Terms are core pages — they cannot be deleted or deactivated.</p>
        <x-button href="{{ route('admin.pages.create') }}">Add Page</x-button>
    </div>
    <form method="GET" class="mb-4 flex flex-wrap items-end gap-3">
        <div><x-label for="q">Search</x-label><x-input name="q" id="q" :value="$filters['q']" placeholder="Title or slug" /></div>

        <div><x-label for="status">Status</x-label>
            <select name="status" id="status" class="form-input">
                <option value="">All</option>
                <option value="active" @selected($filters['status'] === 'active')>Active</option>
                <option value="inactive" @selected($filters['status'] === 'inactive')>Inactive</option>
            </select></div>
        <x-button type="submit" variant="secondary">Filter</x-button>
        <a href="{{ route('admin.pages.index') }}" class="pb-2 text-sm text-blue-600 hover:underline">Reset</a>
    </form>
    <x-card class="overflow-hidden p-0"><div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-graphite-200 text-sm dark:divide-graphite-800">
            <thead class="bg-graphite-50 dark:bg-graphite-900/50"><tr>
                <th class="px-4 py-3 text-left font-semibold">Title</th>
                <th class="px-4 py-3 text-left font-semibold">Slug</th>
                <th class="px-4 py-3 text-left font-semibold">SEO</th>
                <th class="px-4 py-3 text-left font-semibold">Status</th>
                <th class="px-4 py-3 text-right font-semibold">Actions</th>
            </tr></thead>
            <tbody class="divide-y divide-graphite-100 dark:divide-graphite-800">
            @forelse($pages as $page)
                <tr>
                    <td class="px-4 py-3 font-medium">{{ $page->title }} @if($page->isCore())<x-badge color="blue">Core</x-badge>@endif</td>
                    <td class="px-4 py-3 text-graphite-500">/{{ $page->slug }}</td>
                    <td class="px-4 py-3 text-graphite-500">{{ $page->meta_title ? 'Title set' : 'No meta title' }}</td>
                    <td class="px-4 py-3"><x-badge :color="$page->is_active ? 'green' : 'gray'">{{ $page->is_active ? 'Active' : 'Inactive' }}</x-badge></td>
                    <td class="px-4 py-3 text-right"><div class="flex flex-wrap justify-end" style="gap:.25rem .75rem">
                        @if($page->is_active)<a href="{{ url('/'.$page->slug) }}" target="_blank" rel="noopener" class="text-blue-600 hover:underline">View</a>@endif
                        <a href="{{ route('admin.pages.edit', $page) }}" class="text-blue-600 hover:underline">Edit</a>
                        <form method="POST" action="{{ route('admin.pages.duplicate', $page) }}" class="inline">@csrf<button class="text-blue-600 hover:underline">Duplicate</button></form>
                        @unless($page->isCore())
                        <form method="POST" action="{{ route('admin.pages.toggle', $page) }}" class="inline">@csrf @method('PATCH')<button class="text-blue-600 hover:underline">{{ $page->is_active ? 'Deactivate' : 'Activate' }}</button></form>
                        <form method="POST" action="{{ route('admin.pages.destroy', $page) }}" class="inline" onsubmit="return confirm('Delete this page?')">@csrf @method('DELETE')<button class="text-red-600 hover:underline">Delete</button></form>
                        @endunless
                    </div></td>
                </tr>
            @empty
                <tr><td colspan="5" class="px-4 py-8 text-center text-graphite-500">No pages found.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        @if($pages->hasPages())<div class="border-t border-graphite-200 p-4 dark:border-graphite-800">{{ $pages->links() }}</div>@endif
    </x-card>
</x-layouts.admin>
