<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Throwable;

class SystemHealthController extends Controller
{
    public function __invoke(): View
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403);

        $advisories = null;
        $auditFile = storage_path('app/composer-audit.json');
        if (is_file($auditFile)) {
            $decoded = json_decode((string) file_get_contents($auditFile), true);
            $advisories = is_array($decoded) ? count($decoded['advisories'] ?? []) : null;
        }

        $dbOk = true;
        try {
            DB::select('select 1');
        } catch (Throwable) {
            $dbOk = false;
        }

        $storagePath = storage_path('app/public');
        $free = @disk_free_space(base_path());
        $total = @disk_total_space(base_path());

        return view('admin.system.health', [
            'phpVersion' => PHP_VERSION,
            'laravelVersion' => app()->version(),
            'dbOk' => $dbOk,
            'schedulerLastRun' => Cache::get('dscw.scheduler_last_run'),
            'advisories' => $advisories,
            'auditCheckedAt' => is_file($auditFile) ? date('Y-m-d H:i', filemtime($auditFile)) : null,
            'mailMailer' => config('mail.default'),
            'mailFrom' => config('mail.from.address'),
            'queue' => config('queue.default'),
            'cacheStore' => config('cache.default'),
            'storageWritable' => is_writable($storagePath),
            'diskFreeGb' => $free ? round($free / 1073741824, 1) : null,
            'diskTotalGb' => $total ? round($total / 1073741824, 1) : null,
            'debug' => (bool) config('app.debug'),
            'timezone' => config('app.timezone'),
        ]);
    }
}
