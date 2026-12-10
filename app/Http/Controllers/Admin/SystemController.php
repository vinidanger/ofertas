<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Services\PlatformAlerts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Sistema: agendador, fila, tarefas com falha e log de erros do Laravel. */
class SystemController extends Controller
{
    public function index(Request $request)
    {
        $level = $request->query('nivel');
        return view('admin.system', [
            'heartbeat' => Cache::get('scheduler:heartbeat'),
            'jobs' => DB::table('jobs')->selectRaw('queue, COUNT(*) c, MIN(created_at) oldest')->groupBy('queue')->get(),
            'failed' => DB::table('failed_jobs')->latest('failed_at')->limit(50)->get(),
            'logLines' => $this->tail(storage_path('logs/laravel.log'), 400, $level),
            'level' => $level,
            'alerts' => PlatformAlerts::recent(),
            'php' => PHP_VERSION,
            'laravel' => app()->version(),
        ]);
    }

    public function retry(string $uuid)
    {
        Artisan::call('queue:retry', ['id' => [$uuid]]);
        AdminAuditLog::record('system.retry_job', null, ['uuid' => $uuid]);
        return back()->with('success', 'Tarefa devolvida para a fila.');
    }

    public function forget(string $uuid)
    {
        Artisan::call('queue:forget', ['id' => $uuid]);
        return back()->with('success', 'Tarefa removida da lista de falhas.');
    }

    public function runAlerts(PlatformAlerts $alerts)
    {
        $found = $alerts->detect();
        return back()->with($found ? 'error' : 'success', $found ? count($found) . ' alerta(s) ativo(s): ' . implode(' · ', array_column($found, 'title')) : 'Nenhum problema detectado agora.');
    }

    /** Últimas entradas do laravel.log, agrupando linhas de stack trace na entrada. */
    protected function tail(string $file, int $maxEntries, ?string $level): array
    {
        if (!is_file($file)) {
            return [];
        }
        $size = filesize($file);
        $fh = fopen($file, 'r');
        fseek($fh, max(0, $size - 512 * 1024)); // últimos 512 KB
        $content = stream_get_contents($fh);
        fclose($fh);

        $entries = [];
        foreach (preg_split('/\n(?=\[\d{4}-\d{2}-\d{2} )/', $content) as $chunk) {
            if (!preg_match('/^\[(\d{4}-\d{2}-\d{2} [\d:]+)\]\s+\w+\.(\w+):\s(.*)$/s', trim($chunk), $m)) {
                continue;
            }
            $lvl = strtolower($m[2]);
            if ($level && $lvl !== $level) {
                continue;
            }
            $lines = explode("\n", $m[3]);
            $entries[] = ['at' => $m[1], 'level' => $lvl, 'message' => mb_substr($lines[0], 0, 500), 'trace' => mb_substr(implode("\n", array_slice($lines, 1, 25)), 0, 4000)];
        }
        return array_slice(array_reverse($entries), 0, $maxEntries);
    }
}
