<x-layouts.admin title="System Health" breadcrumb="System / Health">
    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        <x-card><p class="text-sm text-graphite-500">Database</p><p class="mt-1 text-lg font-semibold">{{ $dbOk ? 'Connected' : 'Problem' }}</p></x-card>
        <x-card><p class="text-sm text-graphite-500">Scheduler (cron) last run</p><p class="mt-1 text-lg font-semibold">{{ $schedulerLastRun ? \Illuminate\Support\Carbon::parse($schedulerLastRun)->format('d M Y, g:i A') : 'Not recorded yet' }}</p><p class="text-xs text-graphite-500">Runs every minute; unpaid bookings auto-expire.</p></x-card>
        <x-card><p class="text-sm text-graphite-500">Package security advisories</p><p class="mt-1 text-lg font-semibold">{{ $advisories === null ? 'Not checked yet' : $advisories }}</p><p class="text-xs text-graphite-500">{{ $auditCheckedAt ? 'Last checked '.$auditCheckedAt.'. ' : '' }}Checked with composer audit; never auto-installed.</p></x-card>
        <x-card><p class="text-sm text-graphite-500">PHP / Laravel</p><p class="mt-1 text-lg font-semibold">{{ $phpVersion }} / {{ $laravelVersion }}</p><p class="text-xs text-graphite-500">Timezone {{ $timezone }} · Debug {{ $debug ? 'ON' : 'OFF' }}</p></x-card>
        <x-card><p class="text-sm text-graphite-500">Email</p><p class="mt-1 text-lg font-semibold">{{ ucfirst($mailMailer) }}</p><p class="text-xs text-graphite-500">From {{ $mailFrom }}</p></x-card>
        <x-card><p class="text-sm text-graphite-500">Storage</p><p class="mt-1 text-lg font-semibold">{{ $storageWritable ? 'Writable' : 'Not writable' }}</p><p class="text-xs text-graphite-500">@if($diskFreeGb){{ $diskFreeGb }} GB free of {{ $diskTotalGb }} GB · @endif Cache {{ $cacheStore }} · Queue {{ $queue }}</p></x-card>
    </div>
    <p class="mt-4 text-sm text-graphite-500">This page is visible to the Super Admin only. Secrets are never shown here.</p>
</x-layouts.admin>
