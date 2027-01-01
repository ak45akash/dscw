<x-layouts.admin title="Testimonials" breadcrumb="Content / Testimonials">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-graphite-500">Only active + featured reviews appear on the homepage. Hide a review to unapprove it.</p>
        <x-button href="{{ route('admin.testimonials.create') }}">Add Testimonial</x-button>
    </div>
    <form method="GET" class="mb-4 flex flex-wrap items-end gap-3">
        <div><x-label for="q">Search</x-label><x-input name="q" id="q" :value="$filters['q']" placeholder="Name, review or service" /></div>
        <div><x-label for="rating">Rating</x-label>
            <select name="rating" id="rating" class="form-input"><option value="">All ratings</option>
            @for($r = 5; $r >= 1; $r--)<option value="{{ $r }}" @selected($filters['rating'] === (string) $r)>{{ $r }} star</option>@endfor
            </select></div>

        <div><x-label for="status">Status</x-label>
            <select name="status" id="status" class="form-input">
                <option value="">All</option>
                <option value="active" @selected($filters['status'] === 'active')>Active</option>
                <option value="inactive" @selected($filters['status'] === 'inactive')>Inactive</option>
            </select></div>
        <label class="flex items-center gap-2 pb-2 text-sm"><input type="checkbox" name="featured" value="1" @checked($filters['featured'])> Featured only</label>
        <x-button type="submit" variant="secondary">Filter</x-button>
        <a href="{{ route('admin.testimonials.index') }}" class="pb-2 text-sm text-blue-600 hover:underline">Reset</a>
    </form>
    <x-card class="overflow-hidden p-0"><div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-graphite-200 text-sm dark:divide-graphite-800">
            <thead class="bg-graphite-50 dark:bg-graphite-900/50"><tr>
                <th class="px-4 py-3 text-left font-semibold">Order</th>
                <th class="px-4 py-3 text-left font-semibold">Name</th>
                <th class="px-4 py-3 text-left font-semibold">Review</th>
                <th class="px-4 py-3 text-left font-semibold">Rating</th>
                <th class="px-4 py-3 text-left font-semibold">Status</th>
                <th class="px-4 py-3 text-right font-semibold">Actions</th>
            </tr></thead>
            <tbody class="divide-y divide-graphite-100 dark:divide-graphite-800">
            @forelse($testimonials as $testimonial)
                <tr>
                    <td class="px-4 py-3">{{ $testimonial->display_order }}</td>
                    <td class="px-4 py-3"><div class="font-medium">{{ $testimonial->name }}</div>
                        @if($testimonial->is_featured)<x-badge color="blue">Featured</x-badge>@endif
                        <div class="text-xs text-graphite-500">{{ $testimonial->service }}</div></td>
                    <td class="px-4 py-3">{{ Str::limit($testimonial->review, 80) }}</td>
                    <td class="px-4 py-3">{{ $testimonial->rating }}/5</td>
                    <td class="px-4 py-3"><x-badge :color="$testimonial->is_active ? 'green' : 'gray'">{{ $testimonial->is_active ? 'Approved' : 'Hidden' }}</x-badge></td>
                    <td class="px-4 py-3 text-right"><div class="flex flex-wrap justify-end" style="gap:.25rem .75rem">
                        <a href="{{ route('home') }}" target="_blank" rel="noopener" class="text-blue-600 hover:underline">View</a>
                        <a href="{{ route('admin.testimonials.edit', $testimonial) }}" class="text-blue-600 hover:underline">Edit</a>
                        <form method="POST" action="{{ route('admin.testimonials.duplicate', $testimonial) }}" class="inline">@csrf<button class="text-blue-600 hover:underline">Duplicate</button></form>
                        <form method="POST" action="{{ route('admin.testimonials.toggle', $testimonial) }}" class="inline">@csrf @method('PATCH')<input type="hidden" name="field" value="is_active"><button class="text-blue-600 hover:underline">{{ $testimonial->is_active ? 'Hide' : 'Approve' }}</button></form>
                        <form method="POST" action="{{ route('admin.testimonials.toggle', $testimonial) }}" class="inline">@csrf @method('PATCH')<input type="hidden" name="field" value="is_featured"><button class="text-blue-600 hover:underline">{{ $testimonial->is_featured ? 'Unfeature' : 'Feature' }}</button></form>
                        <form method="POST" action="{{ route('admin.testimonials.destroy', $testimonial) }}" class="inline" onsubmit="return confirm('Delete this testimonial?')">@csrf @method('DELETE')<button class="text-red-600 hover:underline">Delete</button></form>
                    </div></td>
                </tr>
            @empty
                <tr><td colspan="6" class="px-4 py-8 text-center text-graphite-500">No testimonials found.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        @if($testimonials->hasPages())<div class="border-t border-graphite-200 p-4 dark:border-graphite-800">{{ $testimonials->links() }}</div>@endif
    </x-card>
</x-layouts.admin>
