<?php

namespace App\Http\Controllers\App;

use App\Models\AccountLog;
use App\Models\Dispatch;
use App\Models\Group;
use App\Models\IntegrationLog;
use Illuminate\Http\Request;

/**
 * Histórico do cliente em abas: envios, atividades (quem fez o quê),
 * integrações (chamadas ao WhatsApp/Shopee/ML) e avisos/erros.
 */
class HistoryController extends AppController
{
    public const TABS = [
        'envios' => 'Envios',
        'integracoes' => 'Integrações',
        'atividade' => 'Atividade',
        'avisos' => 'Avisos e erros',
    ];

    public function index(Request $request)
    {
        $tab = array_key_exists($request->query('aba'), self::TABS) ? $request->query('aba') : 'envios';
        $data = ['tab' => $tab, 'tabs' => self::TABS];

        $data += match ($tab) {
            'envios' => [
                'groups' => Group::orderBy('name')->get(),
                'rows' => Dispatch::with('group', 'product.store', 'offer')
                    ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
                    ->when($request->query('grupo'), fn ($q, $g) => $q->where('group_id', $g))
                    ->when($request->query('de'), fn ($q, $d) => $q->where('sent_at', '>=', $d . ' 00:00:00'))
                    ->when($request->query('ate'), fn ($q, $d) => $q->where('sent_at', '<=', $d . ' 23:59:59'))
                    ->when($request->query('q'), fn ($q, $t) => $q->whereHas('product', fn ($p) => $p->where('title', 'like', "%{$t}%")))
                    ->latest('sent_at')->paginate(40)->withQueryString(),
            ],
            'integracoes' => [
                'rows' => IntegrationLog::where('account_id', $this->account()->id)
                    ->when($request->query('servico'), fn ($q, $s) => $q->where('service', $s))
                    ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
                    ->latest('id')->paginate(50)->withQueryString(),
            ],
            'atividade' => [
                'rows' => AccountLog::with('user')->where('context', 'atividade')->latest('id')->paginate(50)->withQueryString(),
            ],
            'avisos' => [
                'rows' => AccountLog::where('context', '!=', 'atividade')
                    ->when($request->query('nivel'), fn ($q, $l) => $q->where('level', $l))
                    ->latest('id')->paginate(50)->withQueryString(),
            ],
        };

        return view('app.history', $data);
    }

    /** Detalhe de uma chamada de integração da própria conta (JSON para o modal). */
    public function integration(IntegrationLog $log)
    {
        abort_unless($log->account_id === $this->account()->id, 404);
        return response()->json([
            'quando' => $log->created_at->format('d/m/Y H:i:s'),
            'servico' => $log->serviceLabel(),
            'acao' => $log->actionLabel(),
            'status' => $log->status,
            'http' => $log->http_status,
            'tempo_ms' => $log->duration_ms,
            'erro' => $log->error,
            'enviado' => $log->request,
            'resposta' => $log->response,
        ]);
    }
}
