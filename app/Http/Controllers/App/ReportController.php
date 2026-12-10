<?php

namespace App\Http\Controllers\App;

use App\Models\Conversion;
use App\Models\Dispatch;
use App\Models\Group;
use App\Models\LinkClick;
use App\Services\ConversionImporter;
use App\Services\Logging\Activity;
use App\Services\Reports\AccountReport;
use App\Support\Csv;
use Illuminate\Http\Request;

class ReportController extends AppController
{
    protected function period(Request $request): array
    {
        if ($request->filled('de') && $request->filled('ate')) {
            $request->validate(['de' => ['date'], 'ate' => ['date', 'after_or_equal:de']]);
            return [AccountReport::between($request->query('de'), $request->query('ate')), 'custom'];
        }
        $days = (int) $request->query('dias', 30);
        $days = in_array($days, [1, 7, 30, 90], true) ? $days : 30;
        return [AccountReport::forDays($days), $days];
    }

    public function index(Request $request)
    {
        [$report, $days] = $this->period($request);
        $hasReports = $this->limits()->feature($this->account(), 'reports');

        return view('app.reports', [
            'report' => $report,
            'days' => $days,
            'summary' => $report->summary(),
            'daily' => $report->daily(),
            'hours' => $report->byHour(),
            'byGroup' => $report->byGroup(),
            'byStore' => $report->byStore(),
            'topProducts' => $report->topProducts(),
            'failures' => $report->failureReasons(),
            'conversions' => $hasReports ? $report->latestConversions() : collect(),
            'hasReports' => $hasReports,
            'tracking' => Group::where('track_clicks', true)->exists(),
        ]);
    }

    /** Exportações: envios | cliques | vendas */
    public function export(Request $request, string $type)
    {
        [$report] = $this->period($request);
        $range = [$report->from, $report->to];
        $suffix = $report->from->format('Ymd') . '-' . $report->to->format('Ymd');
        Activity::log("Exportou relatório de {$type} ({$report->from->format('d/m/Y')} a {$report->to->format('d/m/Y')}).");

        return match ($type) {
            'envios' => Csv::download("envios-{$suffix}.csv",
                ['Data', 'Status', 'Grupo', 'Loja', 'Produto', 'Preço', 'Preço de referência', 'Desconto %', 'Link de afiliado', 'Erro'],
                (function () use ($range) {
                    foreach (Dispatch::with('group', 'product.store', 'offer')->whereBetween('sent_at', $range)->orderBy('sent_at')->cursor() as $d) {
                        yield [
                            $d->sent_at->format('d/m/Y H:i'), $d->status === 'sent' ? 'Enviada' : 'Falhou', $d->group?->name, $d->product?->store?->name,
                            $d->product?->title, (float) $d->offer?->price, $d->offer?->reference_price ? (float) $d->offer->reference_price : null,
                            (float) $d->offer?->discount_pct, $d->offer?->affiliate_url, $d->error,
                        ];
                    }
                })()),
            'cliques' => Csv::download("cliques-{$suffix}.csv",
                ['Data', 'Grupo', 'Produto', 'Robô/prévia', 'Navegador'],
                (function () use ($range) {
                    foreach (LinkClick::with('link.product', 'link.group')->whereBetween('clicked_at', $range)->orderBy('clicked_at')->cursor() as $c) {
                        yield [$c->clicked_at->format('d/m/Y H:i'), $c->link?->group?->name, $c->link?->product?->title, $c->is_bot ? 'sim' : 'não', $c->user_agent];
                    }
                })()),
            'vendas' => Csv::download("vendas-{$suffix}.csv",
                ['Data da compra', 'Loja', 'Grupo', 'Pedido', 'Status', 'Produto', 'Itens', 'Valor', 'Comissão', 'Sub ID'],
                (function () use ($range) {
                    foreach (Conversion::with('store', 'group')->whereBetween('purchased_at', $range)->orderBy('purchased_at')->cursor() as $c) {
                        yield [$c->purchased_at?->format('d/m/Y H:i'), $c->store?->name, $c->group?->name, $c->external_id, $c->order_status, $c->product_name, $c->items, (float) $c->amount, (float) $c->commission, $c->sub_id];
                    }
                })()),
            default => abort(404),
        };
    }

    /** Atualiza as vendas da Shopee agora (em vez de esperar o agendamento). */
    public function syncConversions(ConversionImporter $importer)
    {
        abort_unless($this->limits()->feature($this->account(), 'reports'), 403, 'Seu plano não inclui relatório de vendas.');
        $r = $importer->importShopee($this->account(), 30);
        Activity::log('Atualizou as vendas da Shopee manualmente.');
        return back()->with($r['error'] ? 'error' : 'success', $r['error'] ? 'Shopee: ' . $r['error'] : "{$r['imported']} venda(s) importada(s) dos últimos 30 dias.");
    }
}
