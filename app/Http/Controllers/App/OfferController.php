<?php

namespace App\Http\Controllers\App;

use App\Jobs\SendOfferJob;
use App\Models\AccountOffer;
use App\Models\Group;
use App\Services\OfferFactory;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Services\Logging\OfferTimeline;
use App\Services\Logging\Activity;

class OfferController extends AppController
{
    public function index(Request $request)
    {
        $status = $request->query('status', 'pending');
        $query = AccountOffer::with('product.store', 'group')
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($request->query('group'), fn ($q, $g) => $q->where('group_id', $g))
            ->when($request->query('store'), fn ($q, $s) => $q->whereHas('product.store', fn ($w) => $w->where('key', $s)))
            ->when($request->query('q'), fn ($q, $term) => $q->whereHas('product', fn ($w) => $w->where('title', 'like', '%' . $term . '%')));

        $query = in_array($status, ['pending', 'approved'], true) ? $query->orderByDesc('score') : $query->latest('updated_at');

        $counts = AccountOffer::selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status');

        return view('app.offers', [
            'offers' => $query->paginate(30)->withQueryString(),
            'status' => $status,
            'counts' => $counts,
            'groups' => Group::orderBy('name')->get(),
            'canManual' => $this->limits()->feature($this->account(), 'manual_offers'),
        ]);
    }

    public function show(AccountOffer $offer)
    {
        $offer->load('product.store', 'group');
        return view('app.offer-show', [
            'offer' => $offer,
            'events' => \App\Models\OfferEvent::with('user')->where('account_offer_id', $offer->id)->orderBy('id')->get(),
            'logs' => \App\Models\IntegrationLog::where('account_id', $offer->account_id)->where('context->account_offer_id', $offer->id)->orderBy('id')->get(),
            'tracked' => \App\Models\TrackedLink::where('account_offer_id', $offer->id)->get(),
        ]);
    }

    public function bulk(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['integer'],
            'action' => ['required', Rule::in(['approve', 'reject', 'pending'])],
        ]);
        $status = ['approve' => 'approved', 'reject' => 'rejected', 'pending' => 'pending'][$data['action']];
        $offers = AccountOffer::whereIn('id', $data['ids'])->whereIn('status', ['pending', 'approved', 'failed', 'rejected'])->get();
        foreach ($offers as $o) {
            $o->update(['status' => $status, 'error' => null]);
            OfferTimeline::add($o, $status === 'approved' ? 'approved' : ($status === 'rejected' ? 'rejected' : 'edited'), $status === 'pending' ? 'Voltou para aguardando aprovação.' : null);
        }
        $n = $offers->count();
        Activity::log(($status === 'approved' ? 'Aprovou' : ($status === 'rejected' ? 'Rejeitou' : 'Reabriu')) . " {$n} oferta(s).");
        return back()->with('success', "{$n} oferta(s) atualizada(s).");
    }

    public function update(Request $request, AccountOffer $offer)
    {
        $data = $request->validate(['caption' => ['nullable', 'string', 'max:3000']]);
        $offer->update(['caption' => $data['caption'] ?: null]);
        OfferTimeline::add($offer, 'edited', $data['caption'] ? 'Legenda personalizada salva.' : 'Voltou a usar o modelo do grupo.');
        return back()->with('success', 'Legenda salva.');
    }

    public function sendNow(AccountOffer $offer)
    {
        if (!in_array($offer->status, ['pending', 'approved', 'failed'], true)) {
            return back()->with('error', 'Esta oferta não pode ser enviada agora (' . $offer->statusLabel() . ').');
        }
        if (!$this->account()->canOperate()) {
            return back()->with('error', 'Sua assinatura não está ativa.');
        }
        if (!$this->limits()->canSendNow($this->account())) {
            return back()->with('error', 'Limite diário de envios do plano atingido.');
        }
        $offer->update(['status' => 'queued', 'error' => null]);
        OfferTimeline::add($offer, 'queued', 'Envio imediato pedido no painel.');
        Activity::log('Mandou enviar agora: ' . mb_substr($offer->product->title, 0, 80));
        SendOfferJob::dispatch($offer->id);
        return back()->with('success', 'Oferta enviada para a fila — sai em instantes.');
    }

    public function manual(Request $request, OfferFactory $factory)
    {
        abort_unless($this->limits()->feature($this->account(), 'manual_offers'), 403, 'Seu plano não inclui ofertas manuais.');
        $data = $request->validate([
            'url' => ['required', 'url', 'max:2000'],
            'groups' => ['required', 'array', 'min:1'],
            'groups.*' => ['integer'],
            'caption' => ['nullable', 'string', 'max:3000'],
        ], ['groups.required' => 'Escolha pelo menos um grupo.']);

        $offers = $factory->createManual($this->account(), $data['url'], $data['groups'], $data['caption'] ?? null, true);
        Activity::log('Criou oferta por link para ' . count($offers) . ' grupo(s): ' . $data['url']);
        return redirect()->route('app.offers.index', ['status' => 'approved'])
            ->with('success', count($offers) . ' oferta(s) criada(s) e aprovada(s). Saem no próximo horário de cada grupo.');
    }
}
