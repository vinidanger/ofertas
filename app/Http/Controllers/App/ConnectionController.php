<?php

namespace App\Http\Controllers\App;

use App\Models\Store;
use App\Models\StoreConnection;
use App\Services\HealthChecker;
use App\Stores\MercadoLivre\MlHttp;
use Illuminate\Http\Request;
use App\Services\Logging\Activity;

class ConnectionController extends AppController
{
    public function index()
    {
        $stores = Store::where('active', true)->orderBy('id')->get();
        $connections = StoreConnection::all()->keyBy('store_id');
        return view('app.connections', compact('stores', 'connections'));
    }

    public function update(Request $request, Store $store)
    {
        $this->ensureOwner();
        $connection = StoreConnection::where('store_id', $store->id)->first();
        if (!$connection) {
            $this->limits()->assertCanAdd($this->account(), 'stores');
            $connection = new StoreConnection(['store_id' => $store->id]);
        }
        $current = $connection->credentials ?? [];

        if ($store->key === 'shopee') {
            $data = $request->validate([
                'app_id' => ['required', 'string', 'max:40'],
                'secret' => [$connection->exists ? 'nullable' : 'required', 'string', 'max:200'],
            ]);
            $credentials = ['app_id' => trim($data['app_id']), 'secret' => trim($data['secret'] ?: ($current['secret'] ?? ''))];
        } else {
            $data = $request->validate([
                'tag' => ['required', 'string', 'max:80'],
                'cookies' => [$connection->exists ? 'nullable' : 'required', 'string'],
            ]);
            $cookies = $data['cookies'] ? MlHttp::normalizeCookies($data['cookies']) : ($current['cookies'] ?? '');
            if ($data['cookies'] && $cookies === '') {
                return back()->withInput()->with('error', 'Não reconheci os cookies colados. Copie o valor do cabeçalho "cookie" completo.');
            }
            $credentials = ['tag' => trim($data['tag']), 'cookies' => $cookies];
        }

        $connection->credentials = $credentials;
        $connection->status = 'pending';
        $connection->last_error = null;
        $connection->save();
        Activity::log("Salvou a conexão {$store->name}.");

        return $this->runTest($connection, 'Dados salvos.');
    }

    public function test(Store $store)
    {
        $connection = StoreConnection::where('store_id', $store->id)->firstOrFail();
        return $this->runTest($connection, '');
    }

    protected function runTest(StoreConnection $connection, string $prefix)
    {
        try {
            $link = app(HealthChecker::class)->testConnection($connection);
            return redirect()->route('app.connections.index')->with('success', trim("{$prefix} Conexão OK! Link de teste gerado: {$link}"));
        } catch (\Throwable $e) {
            return redirect()->route('app.connections.index')->with('error', trim("{$prefix} O teste falhou: " . $e->getMessage()));
        }
    }

    public function destroy(Store $store)
    {
        $this->ensureOwner();
        StoreConnection::where('store_id', $store->id)->delete();
        Activity::log("Desconectou {$store->name}.");
        return redirect()->route('app.connections.index')->with('success', "{$store->name} desconectada.");
    }
}
