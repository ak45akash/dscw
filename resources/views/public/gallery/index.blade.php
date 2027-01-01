<x-layouts.public :seo-title="$seoTitle" :seo-description="$seoDescription">
    <x-page-hero
        badge="Our Work"
        title="Before & After Gallery"
        subtitle="Real results from real customers. See the transformations we deliver through professional washing, detailing, and paint protection."
    />

    <x-breadcrumbs :items="[['label' => 'Home', 'url' => route('home')], ['label' => 'Gallery']]" />

    <section class="py-16 sm:py-20">
        <div class="container-site max-w-4xl">
            <p class="text-lg leading-relaxed text-graphite-600 dark:text-graphite-300">
                Every vehicle that leaves our facility represents our commitment to excellence. This gallery showcases a selection of before-and-after results from our most popular services — paint correction, interior deep cleaning, ceramic coating, headlight restoration, and more. These are not stock photos; they reflect the quality you can expect when you trust Diamond Steam Car Wash with your vehicle.
            </p>
        </div>
    </section>

    @if($featured->isNotEmpty())
    <section class="bg-graphite-50 py-16 dark:bg-graphite-900 sm:py-20">
        <div class="container-site">
            <x-section-heading title="Featured Transformations" class="mb-10" />
            <div class="grid items-stretch gap-6 sm:gap-8 md:grid-cols-2">
                @foreach($featured as $item)
                    <article class="card flex h-full flex-col overflow-hidden">
                        <div class="grid grid-cols-2 gap-1">
                            <div class="relative aspect-[4/3] bg-gradient-to-br from-graphite-300 to-graphite-400 dark:from-graphite-700 dark:to-graphite-600">
                                @if($item->beforeImageUrl())<img src="{{ $item->beforeImageUrl() }}" alt="{{ $item->image_alt ?: $item->title.' before' }}" loading="lazy" class="absolute inset-0 h-full w-full object-cover">@endif
                                <span class="absolute bottom-1 left-1 rounded bg-black/50 px-1.5 py-0.5 text-xs font-medium text-white">Before</span>
                            </div>
                            <div class="relative aspect-[4/3] bg-gradient-to-br from-brand-200 to-brand-400 dark:from-brand-800 dark:to-brand-600">
                                @if($item->afterImageUrl())<img src="{{ $item->afterImageUrl() }}" alt="{{ $item->image_alt ?: $item->title.' after' }}" loading="lazy" class="absolute inset-0 h-full w-full object-cover">@endif
                                <span class="absolute bottom-1 left-1 rounded bg-black/50 px-1.5 py-0.5 text-xs font-medium text-white">After</span>
                            </div>
                        </div>
                        <div class="flex flex-1 flex-col p-5 sm:p-6">
                            <div class="flex flex-wrap items-center gap-2">
                                <x-badge color="blue">{{ $item->category }}</x-badge>
                                <span class="text-xs text-graphite-500">{{ $item->service }}</span>
                            </div>
                            <h3 class="mt-3 text-lg font-semibold">{{ $item->title }}</h3>
                            <p class="mt-2 flex-1 text-sm text-graphite-600 dark:text-graphite-300">{{ $item->description }}</p>
                        </div>
                    </article>
                @endforeach
            </div>
        </div>
    </section>
    @endif

    <section class="py-16 sm:py-20">
        <div class="container-site">
            <x-section-heading title="All Gallery Items" subtitle="Browse our complete collection of service results." class="mb-10" />
            <div class="grid items-stretch gap-5 sm:grid-cols-2 sm:gap-6 lg:grid-cols-3">
                @foreach($items as $item)
                    <article class="card flex h-full flex-col overflow-hidden">
                        <div class="relative aspect-[16/10] bg-gradient-to-br from-graphite-200 to-brand-100 dark:from-graphite-800 dark:to-brand-900">
                            @if($item->afterImageUrl() || $item->beforeImageUrl())<img src="{{ $item->afterImageUrl() ?: $item->beforeImageUrl() }}" alt="{{ $item->image_alt ?: $item->title }}" loading="lazy" class="absolute inset-0 h-full w-full object-cover">@endif
                        </div>
                        <div class="flex flex-1 flex-col p-5">
                            <h3 class="font-semibold">{{ $item->title }}</h3>
                            <p class="mt-1 text-xs text-graphite-500">{{ $item->service }}</p>
                            @if($item->description)
                                <p class="mt-2 flex-1 text-sm text-graphite-600 dark:text-graphite-300">{{ Str::limit($item->description, 120) }}</p>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
        </div>
    </section>

    <section class="bg-brand-700 py-16 text-white sm:py-20">
        <div class="container-site text-center">
            <h2 class="text-3xl font-bold">Want results like these?</h2>
            <p class="mx-auto mt-4 max-w-2xl text-brand-100">Book a service today and experience the Diamond Steam difference for yourself.</p>
            <x-button href="{{ route('booking.index') }}" class="mt-8 bg-white text-brand-700 hover:bg-brand-50">Book Now</x-button>
        </div>
    </section>
</x-layouts.public>
