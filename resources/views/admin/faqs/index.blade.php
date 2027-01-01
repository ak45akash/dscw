<x-layouts.admin title="FAQs" breadcrumb="Content / FAQs">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-graphite-500">Order number controls the sequence on the FAQ page (lower first).</p>
        <x-button href="{{ route('admin.faqs.create') }}">Add FAQ</x-button>
    </div>
    <form method="GET" class="mb-4 flex flex-wrap items-end gap-3">
        <div><x-label for="q">Search</x-label><x-input name="q" id="q" :value="$filters['q']" placeholder="Question or answer" /></div>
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
        <x-button type="submit" variant="secondary">Filter</x-button>
        <a href="{{ route('admin.faqs.index') }}" class="pb-2 text-sm text-blue-600 hover:underline">Reset</a>
    </form>
    <x-card class="overflow-hidden p-0"><div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-graphite-200 text-sm dark:divide-graphite-800">
            <thead class="bg-graphite-50 dark:bg-graphite-900/50"><tr>
                <th class="px-4 py-3 text-left font-semibold">Order</th>
                <th class="px-4 py-3 text-left font-semibold">Question</th>
                <th class="px-4 py-3 text-left font-semibold">Category</th>
                <th class="px-4 py-3 text-left font-semibold">Status</th>
                <th class="px-4 py-3 text-right font-semibold">Actions</th>
            </tr></thead>
            <tbody class="divide-y divide-graphite-100 dark:divide-graphite-800">
            @forelse($faqs as $faq)
                <tr>
                    <td class="px-4 py-3">{{ $faq->display_order }}</td>
                    <td class="px-4 py-3 font-medium">{{ Str::limit($faq->question, 80) }}</td>
                    <td class="px-4 py-3">{{ $faq->category ?: '—' }}</td>
                    <td class="px-4 py-3"><x-badge :color="$faq->is_active ? 'green' : 'gray'">{{ $faq->is_active ? 'Active' : 'Inactive' }}</x-badge></td>
                    <td class="px-4 py-3 text-right"><div class="flex flex-wrap justify-end" style="gap:.25rem .75rem">
                        <a href="{{ route('faq.index') }}" target="_blank" rel="noopener" class="text-blue-600 hover:underline">View</a>
                        <a href="{{ route('admin.faqs.edit', $faq) }}" class="text-blue-600 hover:underline">Edit</a>
                        <form method="POST" action="{{ route('admin.faqs.duplicate', $faq) }}" class="inline">@csrf<button class="text-blue-600 hover:underline">Duplicate</button></form>
                        <form method="POST" action="{{ route('admin.faqs.toggle', $faq) }}" class="inline">@csrf @method('PATCH')<button class="text-blue-600 hover:underline">{{ $faq->is_active ? 'Deactivate' : 'Activate' }}</button></form>
                        <form method="POST" action="{{ route('admin.faqs.destroy', $faq) }}" class="inline" onsubmit="return confirm('Delete this FAQ?')">@csrf @method('DELETE')<button class="text-red-600 hover:underline">Delete</button></form>
                    </div></td>
                </tr>
            @empty
                <tr><td colspan="5" class="px-4 py-8 text-center text-graphite-500">No FAQs found.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        @if($faqs->hasPages())<div class="border-t border-graphite-200 p-4 dark:border-graphite-800">{{ $faqs->links() }}</div>@endif
    </x-card>
</x-layouts.admin>
