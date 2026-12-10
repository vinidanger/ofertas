<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\IntegrationLog;
use Illuminate\Http\Request;

/** Todas as chamadas externas da plataforma, com filtros e detalhe. */
class IntegrationLogController extends Controller
{
    public function index(Request $request)
    {
        $logs = IntegrationLog::with('account')
            ->when($request->query('service'), fn ($q, $s) => $q->where('service', $s))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('action'), fn ($q, $a) => $q->where('action', $a))
            ->when($request->query('account'), fn ($q, $a) => $q->where('account_id', $a))
            ->when($request->query('direction'), fn ($q, $d) => $q->where('direction', $d))
            ->when($request->query('de'), fn ($q, $d) => $q->where('created_at', '>=', $d . ' 00:00:00'))
            ->when($request->query('ate'), fn ($q, $d) => $q->where('created_at', '<=', $d . ' 23:59:59'))
            ->when($request->query('q'), fn ($q, $t) => $q->where(fn ($w) => $w->where('error', 'like', "%{$t}%")->orWhere('endpoint', 'like', "%{$t}%")))
            ->latest('id')->paginate(60)->withQueryString();

        $last24 = IntegrationLog::where('created_at', '>=', now()->subDay())
            ->selectRaw("service, SUM(status = 'success') ok, SUM(status = 'error') err")->groupBy('service')->get()->keyBy('service');

        return view('admin.logs', [
            'logs' => $logs,
            'last24' => $last24,
            'actions' => IntegrationLog::select('action')->distinct()->orderBy('action')->pluck('action'),
            'account' => $request->query('account') ? Account::find($request->query('account')) : null,
        ]);
    }

    public function show(IntegrationLog $log)
    {
        return response()->json([
            'id' => $log->id,
            'quando' => $log->created_at->format('d/m/Y H:i:s'),
            'conta' => $log->account?->name,
            'servico' => $log->serviceLabel(),
            'acao' => $log->actionLabel() . " ({$log->action})",
            'direcao' => $log->direction === 'in' ? 'recebido' : 'enviado',
            'status' => $log->status,
            'http' => $log->http_status,
            'tempo_ms' => $log->duration_ms,
            'endpoint' => $log->endpoint,
            'contexto' => $log->context,
            'erro' => $log->error,
            'enviado' => $log->request,
            'resposta' => $log->response,
        ]);
    }
}
