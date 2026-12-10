@extends('layouts.app')
@section('title', $group->exists ? 'Editar grupo' : 'Novo grupo')

@section('content')
<form method="POST" action="{{ $group->exists ? route('app.groups.update', $group) : route('app.groups.store') }}">
    @csrf
    @if ($group->exists) @method('PUT') @endif

    <div class="row g-4">
        <div class="col-lg-6">
            <div class="card mb-4">
                <div class="card-header">Grupo do WhatsApp</div>
                <div class="card-body">
                    <div class="mb-2 d-flex align-items-end gap-2 flex-wrap">
                        <div style="min-width:150px">
                            <label class="form-label small mb-1">Buscar pelo número</label>
                            <select id="instanceSel" class="form-select form-select-sm">
                                @foreach ($instances as $i)
                                    <option value="{{ $i->id }}" @selected($selected->keys()->first() == $i->id)>{{ $i->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <button type="button" class="btn btn-sm btn-light border" onclick="loadGroups()"><i class="bi bi-arrow-repeat"></i> Buscar grupos</button>
                        <div class="flex-fill" style="min-width:200px">
                            <label class="form-label small mb-1">Grupo</label>
                            <select id="groupPicker" class="form-select form-select-sm"><option value="">Clique em "Buscar grupos"</option></select>
                        </div>
                    </div>
                    <div id="groupMsg" class="small text-muted mb-3"></div>
                    <div class="row g-3">
                        <div class="col-sm-6">
                            <label class="form-label">Nome (para você)</label>
                            <input name="name" id="gName" class="form-control" value="{{ old('name', $group->name) }}" required>
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label">ID do grupo</label>
                            <input name="external_group_id" id="gId" class="form-control font-monospace small" value="{{ old('external_group_id', $group->external_group_id) }}" placeholder="1203...@g.us" required>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card mb-4">
                <div class="card-header d-flex align-items-center">
                    Números que enviam neste grupo
                    @if ($group->exists)
                        <button type="submit" form="verifyForm" class="btn btn-sm btn-light border ms-auto" title="Confere se cada número participa do grupo"><i class="bi bi-person-check"></i> Verificar participação</button>
                    @endif
                </div>
                <div class="card-body">
                    <p class="small text-muted">Marque os admins do grupo conectados no sistema. Antes de cada oferta o sistema escolhe um que <strong>possa enviar agora</strong>: pula quem está desconectado, pausado, no intervalo ou já bateu o limite do dia.</p>
                    @forelse ($instances as $i)
                        @php $u = $usage[$i->id]; $on = $selected->has($i->id); $pivot = $on ? $selected[$i->id]->pivot ?? null : null; @endphp
                        <div class="sender-row {{ $on ? 'on' : '' }}">
                            <input class="form-check-input mt-0" type="checkbox" name="senders[]" value="{{ $i->id }}" id="snd{{ $i->id }}" @checked(in_array($i->id, old('senders', $selected->keys()->all())))>
                            <label for="snd{{ $i->id }}" class="flex-fill">
                                <strong>{{ $i->name }}</strong> <span class="text-muted small">{{ $i->phone ?: '' }}</span>
                                <div class="small">
                                    <span class="status {{ $i->status === 'connected' ? ($u['paused'] ? 'warn' : 'ok') : 'bad' }}">{{ $u['paused'] ? 'Pausado' : $i->statusLabel() }}</span>
                                    <span class="text-muted">· hoje {{ $u['sent_today'] }}/{{ $u['limit_today'] }}</span>
                                    @if ($pivot && $pivot->in_group === 1 || $pivot && $pivot->in_group === true)<span class="text-success">· está no grupo ✔</span>
                                    @elseif ($pivot && ($pivot->in_group === 0 || $pivot->in_group === false))<span class="text-danger">· não está no grupo ✘</span>@endif
                                </div>
                            </label>
                            <div class="sender-prio" title="Ordem (estratégia Prioridade)">
                                <span class="small text-muted">ordem</span>
                                <input type="number" min="1" max="99" name="sender_priority[{{ $i->id }}]" class="form-control form-control-sm" value="{{ old('sender_priority.' . $i->id, $pivot->priority ?? $loop->iteration) }}">
                            </div>
                        </div>
                    @empty
                        <div class="alert alert-warning small mb-0">Conecte um número primeiro em <a href="{{ route('app.whatsapp.index') }}">WhatsApp</a>.</div>
                    @endforelse

                    <div class="mt-3">
                        <label class="form-label small mb-1">Como dividir os envios</label>
                        @foreach (\App\Models\Group::STRATEGIES as $key => $label)
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="sender_strategy" value="{{ $key }}" id="st-{{ $key }}" @checked(old('sender_strategy', $group->sender_strategy ?? 'rotate') === $key)>
                                <label class="form-check-label small" for="st-{{ $key }}">{{ $label }}</label>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header">Ritmo de envio</div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-6"><label class="form-label">Começa às</label><input type="time" name="window_start" class="form-control" value="{{ old('window_start', substr($group->window_start, 0, 5)) }}" required></div>
                        <div class="col-6"><label class="form-label">Para às</label><input type="time" name="window_end" class="form-control" value="{{ old('window_end', substr($group->window_end, 0, 5)) }}" required></div>
                        <div class="col-6"><label class="form-label">Intervalo (min)</label><input type="number" name="min_interval_minutes" min="{{ $intervalFloor }}" class="form-control" value="{{ old('min_interval_minutes', max($intervalFloor, (int) $group->min_interval_minutes)) }}" required><div class="form-text">Mínimo permitido: {{ $intervalFloor }} min.@if ($intervalJitter) O antiban soma uma variação sorteada de até {{ $intervalJitter }}% (ex.: 8 min → entre 8 e {{ round(8 * (1 + $intervalJitter / 100)) }} min), para não repetir sempre o mesmo tempo.@endif</div></div>
                        <div class="col-6"><label class="form-label">Máximo por dia</label><input type="number" name="max_per_day" min="1" class="form-control" value="{{ old('max_per_day', $group->max_per_day) }}" required></div>
                        <div class="col-12">
                            <label class="form-label">Modelo de mensagem</label>
                            <select name="template_id" class="form-select">
                                <option value="">Padrão da plataforma</option>
                                @foreach ($templates as $t)
                                    @continue($t->isGlobal())
                                    <option value="{{ $t->id }}" @selected(old('template_id', $group->template_id) == $t->id)>{{ $t->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        @if ($templates->count() > 1)
                            <div class="col-12">
                                <label class="form-label">Rodízio de modelos <span class="text-muted">(opcional)</span></label>
                                <div class="d-flex flex-wrap gap-3">
                                    @foreach ($templates as $t)
                                        <div class="form-check"><input class="form-check-input" type="checkbox" name="template_ids[]" value="{{ $t->id }}" id="tpl{{ $t->id }}" @checked(in_array($t->id, old('template_ids', $group->template_ids ?? [])))><label class="form-check-label" for="tpl{{ $t->id }}">{{ $t->name }}</label></div>
                                    @endforeach
                                </div>
                                <div class="form-text">Marque 2 ou mais para alternar o texto a cada oferta (deixa as mensagens menos repetitivas). Tem prioridade sobre o modelo único acima.</div>
                            </div>
                        @endif
                    </div>
                    <div class="form-check form-switch mt-3">
                        <input class="form-check-input" type="checkbox" name="auto_approve" value="1" id="auto" @checked(old('auto_approve', $group->auto_approve)) @disabled(!$canAutoApprove)>
                        <label class="form-check-label" for="auto">Enviar automaticamente (sem eu aprovar)</label>
                        @unless ($canAutoApprove)<div class="form-text">Disponível nos planos com envio automático.</div>@endunless
                    </div>
                    <div class="form-check form-switch mt-2">
                        <input class="form-check-input" type="checkbox" name="track_clicks" value="1" id="track" @checked(old('track_clicks', $group->track_clicks))>
                        <label class="form-check-label" for="track">Contar cliques (link passa pelo nosso endereço)</label>
                        <div class="form-text">Mostra quantas pessoas clicaram em cada oferta. O link enviado fica <code>{{ url('/r/abc1234') }}</code> e redireciona para o seu link de afiliado.</div>
                    </div>
                    <div class="form-check form-switch mt-2">
                        <input class="form-check-input" type="checkbox" name="active" value="1" id="active" @checked(old('active', $group->active ?? true))>
                        <label class="form-check-label" for="active">Grupo ativo</label>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card">
                <div class="card-header">Que ofertas este grupo recebe</div>
                <div class="card-body">
                    <label class="form-label">Lojas</label>
                    <div class="mb-3">
                        @foreach ($stores as $s)
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="checkbox" name="stores[]" value="{{ $s->key }}" id="st{{ $s->id }}" @checked(empty($group->stores) || in_array($s->key, old('stores', $group->stores ?? [])))>
                                <label class="form-check-label" for="st{{ $s->id }}">{{ $s->name }}</label>
                            </div>
                        @endforeach
                    </div>
                    <label class="form-label mb-1">Nichos</label>
                    <div class="form-text mt-0 mb-2">Marque o que este grupo recebe. Nada marcado = qualquer produto. A classificação é automática pelo título; o número é quantas ofertas desse nicho existem agora.</div>
                    <div class="niche-grid mb-3">
                        @foreach (\App\Support\Niches::LIST as $key => $n)
                            <input type="checkbox" class="btn-check" name="niches[]" value="{{ $key }}" id="ni-{{ $key }}" autocomplete="off" @checked(in_array($key, old('niches', $group->niches ?? [])))>
                            <label class="niche-chip" for="ni-{{ $key }}">
                                <i class="bi {{ $n['icon'] }}"></i> {{ $n['label'] }}
                                @if (!empty($nicheCounts[$key]))<span class="cnt">{{ $nicheCounts[$key] }}</span>@endif
                            </label>
                        @endforeach
                    </div>
                    <div class="row g-3">
                        <div class="col-6"><label class="form-label">Desconto mínimo (%)</label><input type="number" step="1" name="min_discount" class="form-control" value="{{ old('min_discount', (float) $group->min_discount) }}" required></div>
                        <div class="col-6"><label class="form-label">Nota mínima</label><input type="number" step="0.1" max="5" name="min_rating" class="form-control" value="{{ old('min_rating', (float) $group->min_rating) }}" required></div>
                        <div class="col-6"><label class="form-label">Vendas mínimas</label><input type="number" name="min_sales" class="form-control" value="{{ old('min_sales', $group->min_sales) }}" required></div>
                        <div class="col-6"><label class="form-label">Preço mínimo (R$)</label><input type="number" step="0.01" name="min_price" class="form-control" value="{{ old('min_price', $group->min_price) }}" placeholder="sem mínimo"></div>
                        <div class="col-6"><label class="form-label">Preço máximo (R$)</label><input type="number" step="0.01" name="max_price" class="form-control" value="{{ old('max_price', $group->max_price) }}" placeholder="sem limite"></div>
                        <div class="col-6"><label class="form-label">Comissão mínima (%)</label><input type="number" step="0.1" name="min_commission" class="form-control" value="{{ old('min_commission', $group->min_commission) }}" placeholder="qualquer"><div class="form-text">Só a Shopee informa a comissão; ofertas do ML não são barradas.</div></div>
                        <div class="col-12">
                            <label class="form-label">Ou produtos com estas palavras <span class="text-muted">(opcional)</span></label>
                            <input name="categories" class="form-control" value="{{ old('categories', implode(', ', $group->categories ?? [])) }}" placeholder="ex.: fone, airfryer, tênis">
                            <div class="form-text">Separe por vírgula. Soma com os nichos: entra o que for de um nicho marcado <strong>ou</strong> tiver uma destas palavras.</div>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Nunca enviar produtos com</label>
                            <input name="blacklist" class="form-control" value="{{ old('blacklist', implode(', ', $group->blacklist ?? [])) }}" placeholder="ex.: capinha, película, usado">
                        </div>
                        <div class="col-6"><label class="form-label">Não repetir produto por (dias)</label><input type="number" name="dedup_days" min="0" class="form-control" value="{{ old('dedup_days', $group->dedup_days) }}" required></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="d-flex gap-2 mt-4">
        <button class="btn btn-primary">Salvar grupo</button>
        <a href="{{ route('app.groups.index') }}" class="btn btn-light border">Cancelar</a>
    </div>
</form>

@if ($group->exists)
    <form method="POST" action="{{ route('app.groups.verify', $group) }}" id="verifyForm">@csrf</form>
    <form method="POST" action="{{ route('app.groups.destroy', $group) }}" class="mt-4" data-confirm="Excluir este grupo?">@csrf @method('DELETE')<button class="btn btn-link text-danger p-0">Excluir grupo</button></form>
@endif
@endsection

@push('scripts')
<script>
async function loadGroups() {
    const inst = document.getElementById('instanceSel').value, msg = document.getElementById('groupMsg'), pick = document.getElementById('groupPicker');
    if (!inst) return;
    msg.textContent = 'Buscando grupos…';
    try {
        const r = await fetch(`{{ url('app/whatsapp') }}/${inst}/grupos`, {headers: {'Accept': 'application/json'}});
        const d = await r.json();
        if (!r.ok) { msg.textContent = d.error || 'Não foi possível listar os grupos. Informe o ID manualmente.'; return; }
        // nomes vêm do WhatsApp (texto de terceiros): monta com textContent, nunca com HTML
        pick.replaceChildren(new Option('Escolha um grupo…', ''));
        d.groups.forEach(g => {
            const label = g.name + (g.announce ? ' (só admins enviam)' : '') + (g.participants ? ` · ${g.participants} pessoas` : '') + (g.added ? ' (já cadastrado)' : '');
            const opt = new Option(label, g.id);
            opt.dataset.name = g.name;
            pick.appendChild(opt);
        });
        msg.textContent = d.groups.length + ' grupo(s) encontrados.';
    } catch (e) { msg.textContent = 'Erro ao buscar grupos.'; }
}
document.getElementById('groupPicker').addEventListener('change', e => {
    const o = e.target.selectedOptions[0];
    if (!o || !o.value) return;
    document.getElementById('gId').value = o.value;
    if (!document.getElementById('gName').value) document.getElementById('gName').value = o.dataset.name;
});
</script>
@endpush
