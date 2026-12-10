<?php

namespace App\Http\Controllers\App;

use App\Contracts\WhatsappGateway;
use App\Models\Group;
use App\Models\MessageTemplate;
use App\Models\Store;
use App\Models\WhatsappInstance;
use App\Services\Logging\Activity;
use App\Whatsapp\AntibanPolicy;
use App\Whatsapp\SenderPicker;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class GroupController extends AppController
{
    public function index()
    {
        $groups = Group::with(['senders' => fn ($q) => $q->withoutGlobalScopes()])
            ->withCount(['dispatches as sent_today' => fn ($q) => $q->where('status', 'sent')->where('sent_at', '>=', now()->startOfDay())])
            ->orderBy('id')->get();
        $scheduler = app(\App\Services\Distribution\DispatchScheduler::class);
        return view('app.groups.index', [
            'groups' => $groups,
            'limit' => $this->limits()->limit($this->account(), 'groups'),
            'nextSend' => $groups->mapWithKeys(fn ($g) => [$g->id => $scheduler->status($g)]),
        ]);
    }

    public function create()
    {
        $this->limits()->assertCanAdd($this->account(), 'groups');
        return $this->form(new Group([
            'window_start' => '08:00', 'window_end' => '22:00', 'min_interval_minutes' => 15, 'max_per_day' => 40,
            'min_discount' => 20, 'min_rating' => 4.5, 'min_sales' => 50, 'dedup_days' => 7, 'active' => true, 'sender_strategy' => 'rotate',
        ]));
    }

    public function store(Request $request)
    {
        $this->limits()->assertCanAdd($this->account(), 'groups');
        [$data, $senders] = $this->validated($request);
        $group = Group::create($data);
        $this->syncSenders($group, $senders);
        Activity::log("Cadastrou o grupo \"{$group->name}\" com " . count($senders) . ' número(s).');
        $found = app(\App\Services\Distribution\OfferMatcher::class)->matchGroup($group);
        return redirect()->route('app.groups.index')->with('success', "Grupo \"{$group->name}\" cadastrado." . ($found ? " {$found} oferta(s) do catálogo já entraram para este grupo." : ''));
    }

    public function edit(Group $group)
    {
        return $this->form($group);
    }

    public function update(Request $request, Group $group)
    {
        [$data, $senders] = $this->validated($request, $group);
        $group->update($data);
        $this->syncSenders($group, $senders);
        Activity::log("Editou o grupo \"{$group->name}\".");
        // filtros podem ter mudado: ofertas válidas que agora passam entram (as já existentes não duplicam)
        $found = app(\App\Services\Distribution\OfferMatcher::class)->matchGroup($group->fresh());
        return redirect()->route('app.groups.index')->with('success', 'Grupo atualizado.' . ($found ? " {$found} oferta(s) nova(s) do catálogo entraram." : ''));
    }

    public function destroy(Group $group)
    {
        $group->delete();
        Activity::log("Excluiu o grupo \"{$group->name}\".");
        $this->limits()->enforceGroupLimit($this->account());
        return redirect()->route('app.groups.index')->with('success', 'Grupo removido.');
    }

    /** Mensagem de teste por CADA número do grupo (confirma que todos estão lá e conseguem enviar). */
    public function test(Group $group, WhatsappGateway $whatsapp, SenderPicker $picker)
    {
        $senders = $picker->candidates($group)->filter(fn ($i) => $i->external_instance_id);
        if ($senders->isEmpty()) {
            return back()->with('error', 'Este grupo não tem número de WhatsApp conectado.');
        }
        $ok = [];
        $fail = [];
        foreach ($senders->values() as $n => $instance) {
            if ($instance->status !== 'connected') {
                $fail[] = "{$instance->name} (desconectado)";
                continue;
            }
            try {
                $whatsapp->sendText($instance->external_instance_id, $group->external_group_id, "✅ Teste de envio — " . config('app.name') . "\nNúmero *{$instance->name}* pronto para enviar ofertas neste grupo.");
                $ok[] = $instance->name;
            } catch (\Throwable $e) {
                $fail[] = "{$instance->name} (" . mb_substr($e->getMessage(), 0, 120) . ')';
            }
            if ($n < $senders->count() - 1 && !app()->runningUnitTests()) {
                sleep(3); // não dispara tudo no mesmo segundo
            }
        }
        $msg = ($ok ? 'Teste enviado por: ' . implode(', ', $ok) . '.' : '') . ($fail ? ' Falharam: ' . implode('; ', $fail) . '.' : '');
        return back()->with($fail ? 'error' : 'success', trim($msg));
    }

    /** Confere se cada número realmente participa do grupo (lista os grupos de cada número). */
    public function verify(Group $group, WhatsappGateway $whatsapp)
    {
        $results = [];
        foreach ($group->senders()->withoutGlobalScopes()->get() as $instance) {
            $in = null;
            $note = null;
            if ($instance->status !== 'connected' || !$instance->external_instance_id) {
                $note = 'desconectado';
            } else {
                try {
                    $ids = array_column($whatsapp->listGroups($instance->external_instance_id), 'id');
                    $in = in_array($group->external_group_id, $ids, true);
                } catch (\Throwable $e) {
                    $note = mb_substr($e->getMessage(), 0, 100);
                }
            }
            $group->senders()->updateExistingPivot($instance->id, ['in_group' => $in, 'checked_at' => now()]);
            $results[] = $instance->name . ': ' . ($in === true ? 'está no grupo ✔' : ($in === false ? 'NÃO está no grupo ✘' : "não verificado ({$note})"));
        }
        $bad = collect($results)->contains(fn ($r) => str_contains($r, '✘') || str_contains($r, 'não verificado'));
        return back()->with($bad ? 'error' : 'success', implode(' · ', $results) ?: 'Nenhum número cadastrado no grupo.');
    }

    protected function form(Group $group)
    {
        $antiban = app(AntibanPolicy::class);
        $instances = WhatsappInstance::orderBy('name')->get();
        $selected = $group->exists ? $group->senders()->withoutGlobalScopes()->get()->keyBy('id') : collect();
        if ($selected->isEmpty() && $group->whatsapp_instance_id) {
            $selected = WhatsappInstance::whereKey($group->whatsapp_instance_id)->get()->keyBy('id');
        }
        return view('app.groups.form', [
            'group' => $group,
            'instances' => $instances,
            'selected' => $selected,
            'usage' => $instances->mapWithKeys(fn ($i) => [$i->id => $antiban->summary($i)]),
            'templates' => MessageTemplate::where('active', true)->orderBy('account_id')->orderBy('name')->get(),
            'stores' => Store::where('active', true)->get(),
            'canAutoApprove' => $this->limits()->feature($this->account(), 'auto_approve'),
            'nicheCounts' => $this->nicheCounts(),
            'intervalFloor' => (int) ($antiban->config()['group_interval_floor'] ?? 3),
            'intervalJitter' => $antiban->enabled() ? (int) ($antiban->config()['group_interval_jitter_pct'] ?? 0) : 0,
        ]);
    }

    /** Quantas ofertas válidas do catálogo existem agora em cada nicho (ajuda a escolher). */
    protected function nicheCounts(): array
    {
        $counts = [];
        \App\Models\CatalogOffer::live()->with('product:id,title,category,niches')->get()->each(function ($o) use (&$counts) {
            foreach ((array) ($o->product?->niches ?? []) as $k) {
                $counts[$k] = ($counts[$k] ?? 0) + 1;
            }
        });
        return $counts;
    }

    /** @param array<int, int> $senders id => prioridade */
    protected function syncSenders(Group $group, array $senders): void
    {
        asort($senders);
        $sync = [];
        $p = 1;
        foreach ($senders as $id => $priority) {
            $sync[$id] = ['priority' => $p++, 'active' => true];
        }
        $group->senders()->sync($sync);
        // número principal = o 1º da lista (compatibilidade e tela de grupos)
        $group->update(['whatsapp_instance_id' => array_key_first($sync)]);
    }

    /** @return array{0: array, 1: array<int, int>} [dados do grupo, remetentes id => prioridade] */
    protected function validated(Request $request, ?Group $group = null): array
    {
        $accountId = $this->account()->id;
        $instanceRule = Rule::exists('whatsapp_instances', 'id')->where('account_id', $accountId);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'senders' => ['required_without:whatsapp_instance_id', 'array'],
            'senders.*' => [$instanceRule],
            'sender_priority' => ['nullable', 'array'],
            'sender_priority.*' => ['nullable', 'integer', 'min:1', 'max:99'],
            'whatsapp_instance_id' => ['nullable', $instanceRule],
            'sender_strategy' => ['nullable', Rule::in(array_keys(Group::STRATEGIES))],
            'external_group_id' => ['required', 'string', 'max:120'],
            'template_id' => ['nullable', Rule::exists('message_templates', 'id')->where(fn ($q) => $q->where('account_id', $accountId)->orWhereNull('account_id'))],
            'window_start' => ['required', 'date_format:H:i'],
            'window_end' => ['required', 'date_format:H:i'],
            'min_interval_minutes' => ['required', 'integer', 'min:' . max(1, (int) (app(AntibanPolicy::class)->config()['group_interval_floor'] ?? 3)), 'max:1440'],
            'template_ids' => ['nullable', 'array'],
            'template_ids.*' => [Rule::exists('message_templates', 'id')->where(fn ($q) => $q->where('account_id', $accountId)->orWhereNull('account_id'))],
            'max_per_day' => ['required', 'integer', 'min:1', 'max:500'],
            'stores' => ['nullable', 'array'],
            'stores.*' => ['string', Rule::in(['shopee', 'ml'])],
            'categories' => ['nullable', 'string', 'max:1000'],
            'niches' => ['nullable', 'array'],
            'niches.*' => [Rule::in(array_keys(\App\Support\Niches::LIST))],
            'min_price' => ['nullable', 'numeric', 'min:0'],
            'min_commission' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'blacklist' => ['nullable', 'string', 'max:1000'],
            'min_discount' => ['required', 'numeric', 'min:0', 'max:95'],
            'min_rating' => ['required', 'numeric', 'min:0', 'max:5'],
            'min_sales' => ['required', 'integer', 'min:0'],
            'max_price' => ['nullable', 'numeric', 'min:0'],
            'dedup_days' => ['required', 'integer', 'min:0', 'max:90'],
        ], [
            'senders.required_without' => 'Escolha pelo menos um número para enviar neste grupo.',
        ]);

        // remetentes: id => prioridade (ordem informada; sem ordem = ordem da lista)
        $ids = array_map('intval', $data['senders'] ?? ($data['whatsapp_instance_id'] ? [$data['whatsapp_instance_id']] : []));
        $senders = [];
        foreach ($ids as $pos => $id) {
            $senders[$id] = (int) ($data['sender_priority'][$id] ?? ($pos + 1));
        }

        $split = fn ($s) => array_values(array_filter(array_map('trim', explode(',', (string) $s))));
        $data['categories'] = $split($data['categories'] ?? '') ?: null;
        $data['blacklist'] = $split($data['blacklist'] ?? '') ?: null;
        $data['stores'] = $data['stores'] ?? null;
        $data['niches'] = array_values($data['niches'] ?? []) ?: null;
        if (!empty($data['min_price']) && !empty($data['max_price']) && (float) $data['min_price'] > (float) $data['max_price']) {
            abort(back()->withInput()->with('error', 'O preço mínimo não pode ser maior que o máximo.'));
        }
        $data['template_ids'] = array_values(array_map('intval', $data['template_ids'] ?? [])) ?: null;
        $data['sender_strategy'] = $data['sender_strategy'] ?? 'rotate';
        $data['active'] = $request->boolean('active');
        $data['track_clicks'] = $request->boolean('track_clicks');
        $data['auto_approve'] = $request->boolean('auto_approve') && $this->limits()->feature($this->account(), 'auto_approve');
        unset($data['senders'], $data['sender_priority']);
        $data['whatsapp_instance_id'] = array_key_first($senders);
        return [$data, $senders];
    }
}
