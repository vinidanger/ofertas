<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\IntegrationException;
use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\Store;
use App\Stores\MercadoLivre\MlApi;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Aplicação oficial do Mercado Livre (OAuth) usada para coletar ofertas e conferir preços. */
class MlApiController extends Controller
{
    public function save(Request $request)
    {
        $data = $request->validate([
            'api_client_id' => ['nullable', 'string', 'max:64'],
            'api_client_secret' => ['nullable', 'string', 'max:128'],
            'api_redirect_uri' => ['nullable', 'url', 'max:255'],
            'api_categories' => ['nullable', 'string', 'max:1000'],
            'api_per_category' => ['nullable', 'integer', 'min:10', 'max:50'],
        ]);
        $store = Store::byKey('ml');
        $creds = $store->platform_credentials ?? [];
        $creds['api_client_id'] = trim((string) ($data['api_client_id'] ?? '')) ?: null;
        if (!empty($data['api_client_secret'])) {
            $creds['api_client_secret'] = trim($data['api_client_secret']);
        }
        $creds['api_redirect_uri'] = $data['api_redirect_uri'] ?: null;
        $creds['api_categories'] = strtoupper(preg_replace('/\s+/', '', (string) ($data['api_categories'] ?? ''))) ?: null;
        $store->update(['platform_credentials' => $creds]);
        \App\Models\PlatformSetting::setValue('ml_api_per_category', $data['api_per_category'] ?? null);
        AdminAuditLog::record('ml_api.save');
        return back()->with('success', 'Aplicação do Mercado Livre salva. Agora clique em "Conectar com Mercado Livre".');
    }

    public function connect(Request $request)
    {
        $api = MlApi::platform();
        if (!$api->isConfigured()) {
            return back()->with('error', 'Preencha o Client ID e o Client Secret da aplicação primeiro.');
        }
        $state = Str::random(32);
        $request->session()->put('ml_oauth_state', $state);
        return redirect()->away($api->authorizeUrl($state));
    }

    /** Retorno do OAuth (quando a URI de redirect aponta para este servidor). */
    public function callback(Request $request)
    {
        if ($request->filled('error')) {
            return redirect()->route('admin.health.index')->with('error', 'O Mercado Livre não autorizou: ' . $request->input('error_description', $request->input('error')));
        }
        $expected = $request->session()->pull('ml_oauth_state');
        if (!$expected || !hash_equals($expected, (string) $request->input('state'))) {
            return redirect()->route('admin.health.index')->with('error', 'Retorno do Mercado Livre inválido (state não confere). Clique em conectar de novo.');
        }
        return $this->finish((string) $request->input('code'));
    }

    /**
     * Quando a URI de redirect é outro domínio (ex.: produção) e o navegador não chega a este servidor:
     * o lojista cola a URL para onde o ML mandou (com ?code=...).
     */
    public function paste(Request $request)
    {
        $data = $request->validate(['return_url' => ['required', 'string', 'max:2000']]);
        parse_str((string) parse_url(trim($data['return_url']), PHP_URL_QUERY), $q);
        $code = $q['code'] ?? (preg_match('/^TG-[\w-]+$/', trim($data['return_url'])) ? trim($data['return_url']) : null);
        if (!$code) {
            return back()->with('error', 'Não achei o "code" nessa URL. Cole o endereço completo que apareceu no navegador depois de autorizar.');
        }
        $expected = $request->session()->get('ml_oauth_state');
        if (isset($q['state']) && $expected && !hash_equals($expected, (string) $q['state'])) {
            return back()->with('error', 'Essa URL é de uma tentativa antiga (state não confere). Clique em conectar de novo.');
        }
        $request->session()->forget('ml_oauth_state');
        return $this->finish($code);
    }

    public function disconnect()
    {
        MlApi::platform()->disconnect();
        AdminAuditLog::record('ml_api.disconnect');
        return back()->with('success', 'Mercado Livre desconectado.');
    }

    /** Mostra o que a API liberou para esta aplicação. */
    public function test()
    {
        $api = MlApi::platform();
        $lines = [];
        try {
            $me = $api->get('/users/me');
            $lines[] = 'Conta: ' . ($me['nickname'] ?? '?');
            $category = $api->categories()[0] ?? 'MLB1000';
            $offers = $api->categoryOffers($category, 10);
            $lines[] = ($api->searchBlocked ? 'Busca pública bloqueada para o app → usando os mais vendidos' : 'Busca com desconto liberada')
                . " ({$category}): " . count($offers) . ' produtos, ' . count(array_filter($offers, fn ($o) => $o->originalPrice)) . ' com desconto';
            if ($first = $offers[0] ?? null) {
                $lines[] = 'Ex.: ' . Str::limit($first->title, 60) . ' — R$ ' . number_format($first->price, 2, ',', '.')
                    . ($first->originalPrice ? ' (de R$ ' . number_format($first->originalPrice, 2, ',', '.') . ')' : '');
            }
        } catch (IntegrationException $e) {
            return back()->with('error', implode(' · ', $lines) . ($lines ? ' · ' : '') . $e->getMessage());
        }
        return back()->with('success', implode(' · ', $lines));
    }

    protected function finish(string $code)
    {
        try {
            MlApi::platform()->exchangeCode($code);
        } catch (IntegrationException $e) {
            return redirect()->route('admin.health.index')->with('error', $e->getMessage());
        }
        AdminAuditLog::record('ml_api.connect');
        return redirect()->route('admin.health.index')->with('success', 'Mercado Livre conectado pela API oficial. A coleta automática passa a usar a API.');
    }
}
