@extends('layouts.admin')
@section('title', 'API do WhatsApp')

@section('content')
@php
    use App\Whatsapp\WhatsappApiConfig;
    $test = session('wa_test');
@endphp
<div class="row g-4">
    <div class="col-xl-8">
        {{-- PROVEDOR --}}
        <div class="card mb-4">
            <div class="card-header">Provedor de WhatsApp</div>
            <div class="card-body">
                <form method="POST" action="{{ route('admin.whatsapp-api.driver') }}" class="d-flex flex-wrap gap-3">
                    @csrf @method('PUT')
                    <label class="border rounded-3 p-3 flex-fill {{ $driver === 'wzax' ? 'border-2' : '' }}" style="cursor:pointer;{{ $driver === 'wzax' ? 'border-color:var(--accent)!important' : '' }}">
                        <input type="radio" name="driver" value="wzax" class="form-check-input me-1" @checked($driver === 'wzax') onchange="this.form.submit()">
                        <strong>wZax</strong> <span class="badge badge-soft">padrão</span>
                        <div class="small text-muted mt-1">Integração nativa com wzax.cloud: rotas, campos, QR Code, grupos e eventos já configurados. Só precisa do token da conta.</div>
                    </label>
                    <label class="border rounded-3 p-3 flex-fill {{ $driver === 'custom' ? 'border-2' : '' }}" style="cursor:pointer;{{ $driver === 'custom' ? 'border-color:var(--accent)!important' : '' }}">
                        <input type="radio" name="driver" value="custom" class="form-check-input me-1" @checked($driver === 'custom') onchange="this.form.submit()">
                        <strong>API própria</strong>
                        <div class="small text-muted mt-1">Outra API de WhatsApp: você informa URL, autenticação, rotas e nomes de campos.</div>
                    </label>
                </form>
            </div>
        </div>

        @if ($driver === 'wzax')
            <form method="POST" action="{{ route('admin.whatsapp-api.wzax') }}" class="card mb-4">
                @csrf @method('PUT')
                <div class="card-header d-flex align-items-center">wZax <span class="ms-2 status {{ $wzaxTokenHint ? 'ok' : 'bad' }}">{{ $wzaxTokenHint ? 'token configurado' : 'falta o token' }}</span></div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-8">
                            <label class="form-label">Token da API da sua conta wZax</label>
                            <input type="password" name="wzax_token" class="form-control font-monospace" placeholder="{{ $wzaxTokenHint ? $wzaxTokenHint . ' (deixe vazio para manter)' : 'cole o token' }}" autocomplete="off">
                            <div class="form-text">No wZax: <strong>Configurações → Token da API</strong>. Ele cria e remove os números dos clientes; o envio usa o token de cada número, gerado automaticamente.</div>
                        </div>
                        <div class="col-md-4"><label class="form-label">Tempo limite (s)</label><input type="number" name="timeout" class="form-control" value="{{ old('timeout', $cfg['timeout'] ?? 30) }}" required></div>
                        <div class="col-md-8"><label class="form-label">Endereço do wZax</label><input name="wzax_base_url" class="form-control" value="{{ old('wzax_base_url', $cfg['wzax']['base_url'] ?? 'https://wzax.cloud') }}" required></div>
                        <div class="col-md-12">
                            <label class="form-label">Token da instância que envia os avisos da plataforma <span class="text-muted">(opcional)</span></label>
                            <input name="notify_instance" class="form-control font-monospace" value="{{ old('notify_instance', $cfg['notify_instance'] ?? '') }}" placeholder="vazio = avisos só no painel">
                            <div class="form-text">Um número seu no wZax para avisar clientes (cobrança, número desconectado) e você (alertas). Em <strong>Instâncias → [instância] → Integração via API</strong>.</div>
                        </div>
                    </div>
                    <div class="form-check form-switch mt-3">
                        <input class="form-check-input" type="checkbox" name="webhook_enabled" value="1" id="wh" @checked($cfg['wzax']['webhook_enabled'] ?? true)>
                        <label class="form-check-label" for="wh">Receber eventos do wZax (conectou, desconectou, QR, bloqueio temporário)</label>
                    </div>
                    <div class="small mt-1 {{ $wzaxWebhook ? 'text-muted' : 'text-warning-emphasis' }}">
                        @if ($wzaxWebhook)
                            Os números criados a partir de agora já saem com o webhook configurado.
                        @else
                            O sistema ainda não está num endereço público com HTTPS ({{ config('app.url') }}), então o wZax não consegue avisar. Enquanto isso o status é conferido a cada 6 horas e ao abrir a tela de WhatsApp.
                        @endif
                    </div>
                    <div class="alert alert-light border small mt-3 mb-0">
                        <strong>O que já vem pronto:</strong> criar número e QR Code, status, lista de grupos, envio de texto e de imagem (a foto do produto é baixada e enviada em base64, como o wZax pede), remoção do número, eventos e o antiban do próprio wZax (quando ele pede para esperar, o sistema espera o tempo indicado e devolve a oferta para a fila).
                    </div>
                </div>
                <div class="card-footer bg-white"><button class="btn btn-primary">Salvar wZax</button></div>
            </form>
        @endif

        @if ($driver === 'custom')
        <p class="text-muted" style="max-width:860px">Use <code>{instance}</code> no caminho onde vai o ID do número. Os campos de resposta aceitam caminho com ponto (ex.: <code>data.instance.id</code>).</p>
        <form method="POST" action="{{ route('admin.whatsapp-api.update') }}">
            @csrf @method('PUT')

            <div class="card mb-4">
                <div class="card-header">Conexão</div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-8"><label class="form-label">URL base da API</label><input name="base_url" class="form-control" value="{{ old('base_url', $cfg['base_url']) }}" placeholder="https://api.seudominio.com" required></div>
                        <div class="col-md-4"><label class="form-label">Tempo limite (s)</label><input type="number" name="timeout" class="form-control" value="{{ old('timeout', $cfg['timeout'] ?? 30) }}" required></div>
                        <div class="col-md-12"><label class="form-label">Token</label><input type="password" name="token" class="form-control font-monospace" placeholder="{{ $hasToken ? $tokenHint . ' (deixe vazio para manter)' : 'não configurado' }}" autocomplete="off"></div>
                        <div class="col-md-4">
                            <label class="form-label">Token vai em</label>
                            <select name="auth_location" class="form-select">
                                <option value="header" @selected(old('auth_location', $cfg['auth_location'] ?? 'header') === 'header')>Cabeçalho (header)</option>
                                <option value="query" @selected(old('auth_location', $cfg['auth_location'] ?? 'header') === 'query')>Parâmetro na URL</option>
                            </select>
                        </div>
                        <div class="col-md-3"><label class="form-label">Nome do cabeçalho</label><input name="auth_header" class="form-control" value="{{ old('auth_header', $cfg['auth_header'] ?? 'Authorization') }}"></div>
                        <div class="col-md-3"><label class="form-label">Prefixo</label><input name="auth_prefix" class="form-control" value="{{ old('auth_prefix', $cfg['auth_prefix'] ?? '') }}" placeholder="Bearer "></div>
                        <div class="col-md-2"><label class="form-label">Parâmetro</label><input name="auth_query_param" class="form-control" value="{{ old('auth_query_param', $cfg['auth_query_param'] ?? 'token') }}"></div>
                    </div>
                </div>
            </div>

            <div class="card mb-4">
                <div class="card-header">Rotas</div>
                <div class="table-responsive">
                    <table class="table">
                        <tbody>
                        @foreach (WhatsappApiConfig::ROUTES as $key => $label)
                            @php [$m, $p] = $cfg['routes'][$key] ?? ['POST', '']; @endphp
                            <tr>
                                <td class="small" style="width:34%">{{ $label }}</td>
                                <td style="width:120px">
                                    <select name="routes[{{ $key }}][method]" class="form-select form-select-sm">
                                        @foreach (['GET', 'POST', 'PUT', 'PATCH', 'DELETE'] as $verb)<option @selected(old("routes.$key.method", $m) === $verb)>{{ $verb }}</option>@endforeach
                                    </select>
                                </td>
                                <td><input name="routes[{{ $key }}][path]" class="form-control form-control-sm font-monospace" value="{{ old("routes.$key.path", $p) }}" @required(!in_array($key, WhatsappApiConfig::OPTIONAL_ROUTES, true))></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="row g-4 mb-4">
                <div class="col-md-6">
                    <div class="card h-100">
                        <div class="card-header">Campos que enviamos</div>
                        <div class="card-body">
                            @foreach (WhatsappApiConfig::REQUEST_FIELDS as $key => $label)
                                <div class="mb-2"><label class="form-label small mb-1">{{ $label }}</label><input name="fields[{{ $key }}]" class="form-control form-control-sm font-monospace" value="{{ old("fields.$key", $cfg['fields'][$key] ?? '') }}"></div>
                            @endforeach
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="card h-100">
                        <div class="card-header">Onde ler a resposta</div>
                        <div class="card-body">
                            @foreach (WhatsappApiConfig::RESPONSE_FIELDS as $key => $label)
                                <div class="mb-2"><label class="form-label small mb-1">{{ $label }}</label><input name="fields[{{ $key }}]" class="form-control form-control-sm font-monospace" value="{{ old("fields.$key", $cfg['fields'][$key] ?? '') }}"></div>
                            @endforeach
                            <div class="mb-2"><label class="form-label small mb-1">Valores de status que significam "conectado" (vírgula)</label><input name="connected_values" class="form-control form-control-sm" value="{{ old('connected_values', implode(', ', $cfg['connected_values'] ?? [])) }}"></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card mb-4">
                <div class="card-header">Avisos da plataforma para os clientes</div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-6"><label class="form-label">ID da instância que envia os avisos</label><input name="notify_instance" class="form-control font-monospace" value="{{ old('notify_instance', $cfg['notify_instance'] ?? '') }}" placeholder="vazio = não envia avisos por WhatsApp"></div>
                        <div class="col-md-6"><label class="form-label">Formato do contato</label><input name="notify_chat_format" class="form-control font-monospace" value="{{ old('notify_chat_format', $cfg['notify_chat_format'] ?? '{phone}') }}" required><div class="form-text"><code>{phone}</code> vira 55 + DDD + número. Ex.: <code>{phone}@s.whatsapp.net</code></div></div>
                    </div>
                    <div class="form-text mt-2">Usado para cobrança, cookie expirado, WhatsApp desconectado e alertas para você.</div>
                </div>
            </div>

            <button class="btn btn-primary">Salvar configuração</button>
        </form>
        @endif

        {{-- ANTIBAN --}}
        @php $ab = $antiban; $v = fn ($k) => old($k, $ab[$k] ?? ''); @endphp
        <form method="POST" action="{{ route('admin.whatsapp-api.antiban') }}" class="mt-5" id="antibanForm">
            @csrf @method('PUT')
            <div class="d-flex align-items-center flex-wrap gap-2 mb-2">
                <h2 class="h5 fw-bold mb-0" id="antiban"><i class="bi bi-shield-check" style="color:var(--accent)"></i> Antiban e ritmo de envio</h2>
                <div class="form-check form-switch ms-3 mb-0">
                    <input class="form-check-input" type="checkbox" name="enabled" value="1" id="abOn" @checked($v('enabled'))>
                    <label class="form-check-label fw-semibold" for="abOn">Ativado</label>
                </div>
            </div>
            <p class="text-muted small" style="max-width:860px">Todo envio passa por estas regras antes de sair. Elas valem <strong>por número de WhatsApp</strong>, somando todos os grupos daquele número, e se aplicam a todos os clientes. Objetivo: ritmo de pessoa, não de robô. Nenhuma regra impede ban se as pessoas denunciarem: entrada só por link de convite continua sendo o principal.</p>

            <div class="card mb-3">
                <div class="card-body d-flex flex-wrap align-items-center gap-2">
                    <span class="small fw-semibold me-1">Aplicar um perfil:</span>
                    @foreach (['conservador' => ['Conservador', 'número novo ou já tomou ban'], 'equilibrado' => ['Equilibrado', 'recomendado'], 'agressivo' => ['Agressivo', 'número antigo e grupos grandes']] as $key => [$label, $hint])
                        <button type="button" class="btn btn-sm btn-light border" onclick="applyPreset('{{ $key }}')" title="{{ $hint }}">{{ $label }} <span class="text-muted">· {{ $hint }}</span></button>
                    @endforeach
                    <span class="small text-muted">(preenche os campos; ainda precisa salvar)</span>
                </div>
            </div>

            <div class="row g-3">
                <div class="col-md-6">
                    <div class="card h-100">
                        <div class="card-header"><i class="bi bi-moon"></i> Horário de silêncio</div>
                        <div class="card-body">
                            <div class="row g-2">
                                <div class="col-6"><label class="form-label small">Começa</label><input type="time" name="quiet_start" class="form-control form-control-sm" value="{{ $v('quiet_start') }}"></div>
                                <div class="col-6"><label class="form-label small">Termina</label><input type="time" name="quiet_end" class="form-control form-control-sm" value="{{ $v('quiet_end') }}"></div>
                            </div>
                            <div class="form-text">Nenhum número envia nesse horário, mesmo que o grupo permita. Deixe os dois vazios para desligar.</div>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="card h-100">
                        <div class="card-header"><i class="bi bi-stopwatch"></i> Intervalos inteligentes</div>
                        <div class="card-body">
                            <label class="form-label small mb-1">Entre duas mensagens do mesmo número (segundos, sorteado)</label>
                            <div class="input-group input-group-sm mb-2"><input type="number" name="gap_min_seconds" class="form-control" value="{{ $v('gap_min_seconds') }}"><span class="input-group-text">a</span><input type="number" name="gap_max_seconds" class="form-control" value="{{ $v('gap_max_seconds') }}"></div>
                            <div class="row g-2">
                                <div class="col-6"><label class="form-label small mb-1">Intervalo mínimo por grupo (min)</label><input type="number" name="group_interval_floor" class="form-control form-control-sm" value="{{ $v('group_interval_floor') }}"></div>
                                <div class="col-6"><label class="form-label small mb-1">Mesmo produto em outro grupo (min)</label><input type="number" name="same_product_gap_minutes" class="form-control form-control-sm" value="{{ $v('same_product_gap_minutes') }}"></div>
                            </div>
                            <div class="row g-2 mt-1">
                                <div class="col-6"><label class="form-label small mb-1">Variação sorteada no intervalo do grupo (%)</label><input type="number" name="group_interval_jitter_pct" min="0" max="300" class="form-control form-control-sm" value="{{ $v('group_interval_jitter_pct') }}"></div>
                                <div class="col-6 small text-muted d-flex align-items-end">Ex.: grupo de 8 min com 60% → cada envio sai entre 8 e 13 min.</div>
                            </div>
                            <div class="form-text">Evita a mesma oferta "pipocar" em todos os grupos do número no mesmo minuto, e a minutagem fixa entre ofertas.</div>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="card h-100">
                        <div class="card-header"><i class="bi bi-speedometer"></i> Limites por número</div>
                        <div class="card-body">
                            <div class="row g-2">
                                <div class="col-6"><label class="form-label small mb-1">Máximo por hora</label><input type="number" name="max_per_hour" class="form-control form-control-sm" value="{{ $v('max_per_hour') }}"></div>
                                <div class="col-6"><label class="form-label small mb-1">Máximo por dia</label><input type="number" name="max_per_day" class="form-control form-control-sm" value="{{ $v('max_per_day') }}"></div>
                            </div>
                            <hr class="my-2">
                            <div class="small fw-semibold mb-1">Pausa programada (antirrobô)</div>
                            <div class="row g-2">
                                <div class="col-4"><label class="form-label small mb-1">Após N msgs</label><input type="number" name="burst_size" class="form-control form-control-sm" value="{{ $v('burst_size') }}"></div>
                                <div class="col-8"><label class="form-label small mb-1">Descansa (min, sorteado)</label><div class="input-group input-group-sm"><input type="number" name="burst_pause_min_minutes" class="form-control" value="{{ $v('burst_pause_min_minutes') }}"><span class="input-group-text">a</span><input type="number" name="burst_pause_max_minutes" class="form-control" value="{{ $v('burst_pause_max_minutes') }}"></div></div>
                            </div>
                            <div class="form-text">Depois de uma sequência de mensagens o número "descansa", como uma pessoa faria. 0 desliga.</div>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="card h-100">
                        <div class="card-header d-flex align-items-center"><i class="bi bi-thermometer-half me-1"></i> Aquecimento de número novo
                            <div class="form-check form-switch ms-auto mb-0"><input class="form-check-input" type="checkbox" name="warmup_enabled" value="1" @checked($v('warmup_enabled'))></div>
                        </div>
                        <div class="card-body">
                            <div class="row g-2">
                                <div class="col-6"><label class="form-label small mb-1">Começa com (msgs/dia)</label><input type="number" name="warmup_start_per_day" class="form-control form-control-sm" value="{{ $v('warmup_start_per_day') }}"></div>
                                <div class="col-6"><label class="form-label small mb-1">Chega ao máximo em (dias)</label><input type="number" name="warmup_days" class="form-control form-control-sm" value="{{ $v('warmup_days') }}"></div>
                            </div>
                            <div class="form-text">O limite diário sobe um pouco por dia, contando da primeira conexão do número. Ex.: 20/dia no 1º dia, chegando ao máximo no último.</div>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="card h-100">
                        <div class="card-header d-flex align-items-center"><i class="bi bi-keyboard me-1"></i> Digitando e variação
                            <div class="form-check form-switch ms-auto mb-0"><input class="form-check-input" type="checkbox" name="typing_enabled" value="1" @checked($v('typing_enabled'))></div>
                        </div>
                        <div class="card-body">
                            <div class="row g-2">
                                <div class="col-6"><label class="form-label small mb-1">Velocidade (letras/s)</label><input type="number" name="typing_chars_per_second" class="form-control form-control-sm" value="{{ $v('typing_chars_per_second') }}"></div>
                                <div class="col-6"><label class="form-label small mb-1">Máximo (segundos)</label><input type="number" name="typing_max_seconds" class="form-control form-control-sm" value="{{ $v('typing_max_seconds') }}"></div>
                            </div>
                            <div class="form-text">Mostra "digitando…" pelo tempo proporcional ao texto antes de enviar (precisa da rota opcional acima; sem ela, só espera).</div>
                            <div class="form-check form-switch mt-2"><input class="form-check-input" type="checkbox" name="rotate_templates" value="1" id="abRot" @checked($v('rotate_templates'))><label class="form-check-label small" for="abRot">Alternar entre os modelos de mensagem do cliente (quando o grupo não fixou um)</label></div>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="card h-100">
                        <div class="card-header"><i class="bi bi-exclamation-octagon"></i> Proteção contra falhas</div>
                        <div class="card-body">
                            <div class="row g-2">
                                <div class="col-6"><label class="form-label small mb-1">Pausar após N falhas seguidas</label><input type="number" name="failure_pause_after" class="form-control form-control-sm" value="{{ $v('failure_pause_after') }}"></div>
                                <div class="col-6"><label class="form-label small mb-1">Por quanto tempo (min)</label><input type="number" name="failure_pause_minutes" class="form-control form-control-sm" value="{{ $v('failure_pause_minutes') }}"></div>
                                <div class="col-12"><label class="form-label small mb-1">Se a API responder HTTP 429 (muitas requisições), pausar por (min)</label><input type="number" name="rate_limit_pause_minutes" class="form-control form-control-sm" value="{{ $v('rate_limit_pause_minutes') }}"></div>
                            </div>
                            <div class="form-text">O cliente é avisado no painel e no WhatsApp, e pode retomar manualmente.</div>
                        </div>
                    </div>
                </div>
            </div>
            <button class="btn btn-primary mt-3">Salvar regras antiban</button>
        </form>
    </div>

    <div class="col-xl-4">
        <div class="card" style="position:sticky;top:80px">
            <div class="card-header">Testar</div>
            <div class="card-body">
                <form method="POST" action="{{ route('admin.whatsapp-api.test') }}">
                    @csrf
                    @if ($driver === 'wzax')
                        <button name="test" value="account" class="btn btn-sm btn-light border w-100 mb-3" formnovalidate>Testar token da conta (listar instâncias)</button>
                    @endif
                    <div class="mb-2"><label class="form-label small">{{ $driver === 'wzax' ? 'Token da instância' : 'ID da instância' }}</label><input name="instance" class="form-control form-control-sm font-monospace" value="{{ old('instance', $cfg['notify_instance'] ?? '') }}"></div>
                    <div class="mb-2"><label class="form-label small">Enviar para (só no teste de envio)</label><input name="to" class="form-control form-control-sm font-monospace" value="{{ old('to') }}" placeholder="5511999999999 ou ID do grupo"></div>
                    <div class="d-grid gap-2">
                        <button name="test" value="status" class="btn btn-sm btn-light border">Consultar status</button>
                        <button name="test" value="groups" class="btn btn-sm btn-light border">Listar grupos</button>
                        <button name="test" value="send_text" class="btn btn-sm btn-primary">Enviar mensagem de teste</button>
                    </div>
                </form>
                <div class="small text-muted mt-2">Salve antes de testar. Cada teste também aparece em Logs de integração.</div>

                @if ($test)
                    <hr>
                    <div class="alert alert-{{ $test['ok'] ? 'success' : 'danger' }} small mb-2">{{ $test['message'] }}</div>
                    @if ($test['interpreted'])
                        <div class="small fw-semibold">O sistema entendeu:</div>
                        <pre class="small bg-light border rounded p-2 mb-2" style="white-space:pre-wrap">{{ json_encode($test['interpreted'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                    @endif
                    @if ($test['raw'])
                        <div class="small fw-semibold">Resposta da API (HTTP {{ $test['raw']['status'] }}):</div>
                        <pre class="small bg-light border rounded p-2 mb-0" style="white-space:pre-wrap;max-height:300px;overflow:auto">{{ \Illuminate\Support\Str::limit(json_encode($test['raw']['body'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 3000) }}</pre>
                    @endif
                @endif
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
const abPresets = @json($presets);
function applyPreset(name) {
    const form = document.getElementById('antibanForm');
    Object.entries(abPresets[name] || {}).forEach(([k, v]) => { const el = form.querySelector(`[name="${k}"]`); if (el) el.value = v; });
    form.querySelector('[name=enabled]').checked = true;
    form.scrollIntoView({behavior: 'smooth'});
}
</script>
@endpush
