<?php

use App\Billing\SubscriptionService;
use App\Jobs\CollectStoreJob;
use App\Models\AccountOffer;
use App\Models\CatalogOffer;
use App\Models\Dispatch;
use App\Models\PriceHistory;
use App\Models\Product;
use App\Services\Catalog\CatalogCollector;
use App\Services\Distribution\DispatchScheduler;
use App\Services\Distribution\OfferMatcher;
use App\Services\HealthChecker;
use App\Stores\Shopee\ShopeeClient;
use App\Stores\StoreRegistry;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Comandos
|--------------------------------------------------------------------------
*/

Artisan::command('catalog:collect {store? : shopee|ml (vazio = todas)} {--sync : roda agora, sem fila} {--force : roda mesmo sem credencial/coleta desligada}', function (StoreRegistry $registry, CatalogCollector $collector, OfferMatcher $matcher) {
    $keys = $this->argument('store') ? [$this->argument('store')] : $registry->keys();
    foreach ($keys as $key) {
        if (!$this->option('force') && ($reason = $collector->skipReason($key))) {
            $this->line("{$key}: pulada — {$reason}");
            continue;
        }
        if ($this->option('sync')) {
            $r = $collector->collect($key, (bool) $this->option('force'));
            $this->info("{$key}: {$r['seen']} produtos lidos, {$r['offers']} ofertas novas" . ($r['error'] ? " — ERRO: {$r['error']}" : ''));
            $matched = $matcher->matchPending();
            \App\Models\CollectRun::whereKey($r['run_id'] ?? 0)->update(['matched' => $matched]);
            $this->info('Distribuídas: ' . $matched);
        } else {
            CollectStoreJob::dispatch($key);
            $this->info("{$key}: coleta enfileirada");
        }
    }
})->purpose('Coleta ofertas do catálogo global');

Artisan::command('offers:match', function (OfferMatcher $matcher) {
    $this->info('Ofertas distribuídas: ' . $matcher->matchPending());
})->purpose('Distribui ofertas do catálogo para os grupos dos clientes');

Artisan::command('offers:dispatch', function (DispatchScheduler $scheduler) {
    $this->info('Enfileiradas: ' . $scheduler->run());
})->purpose('Enfileira o próximo envio de cada grupo pronto');

Artisan::command('offers:expire', function () {
    $a = CatalogOffer::where('status', 'live')->whereNotNull('expires_at')->where('expires_at', '<', now())->update(['status' => 'expired']);
    // oferta do catálogo velha (sem ser vista há 6h) expira
    $b = CatalogOffer::where('status', 'live')->whereHas('product', fn ($q) => $q->where('last_seen_at', '<', now()->subHours(6)))->update(['status' => 'expired']);
    $c = AccountOffer::withoutGlobalScopes()->whereIn('status', ['pending', 'approved'])->where('origin', 'catalog')
        ->whereHas('catalogOffer', fn ($q) => $q->where('status', 'expired'))->update(['status' => 'expired']);
    $d = AccountOffer::withoutGlobalScopes()->where('status', 'pending')->where('created_at', '<', now()->subHours(48))->update(['status' => 'expired']);
    $e = AccountOffer::withoutGlobalScopes()->where('status', 'queued')->where('updated_at', '<', now()->subMinutes(30))->update(['status' => 'approved']);
    $this->info("catálogo: {$a}+{$b} · contas: {$c}+{$d} expiradas · {$e} destravadas");
})->purpose('Expira ofertas vencidas e destrava fila');

Artisan::command('connections:check', function (HealthChecker $health) {
    $r = $health->checkConnections();
    $this->info("Lojas: {$r['ok']} ok, {$r['failed']} com erro · WhatsApp: " . $health->checkInstances() . ' verificados');
})->purpose('Testa conexões de loja e WhatsApp de todos os clientes');

Artisan::command('watchlist:check', function (HealthChecker $health) {
    $this->info('Ofertas criadas pela watchlist: ' . $health->checkWatchlist());
})->purpose('Verifica preço-alvo dos produtos vigiados');

Artisan::command('subscriptions:sweep', function (SubscriptionService $subs) {
    $this->info(json_encode($subs->sweep()));
})->purpose('Vence trials, marca atraso, suspende e gera faturas Pix');

Artisan::command('maintenance:prune', function () {
    $days = (int) config('ofertas.curation.history_keep_days', 180);
    $h = PriceHistory::where('captured_at', '<', now()->subDays($days))->delete();
    $d = Dispatch::withoutGlobalScopes()->where('sent_at', '<', now()->subYear())->delete();
    $o = AccountOffer::withoutGlobalScopes()->whereIn('status', ['expired', 'rejected'])->where('updated_at', '<', now()->subDays(30))->delete();
    $c = CatalogOffer::where('status', 'expired')->where('updated_at', '<', now()->subDays(30))->whereDoesntHave('accountOffers')->delete();
    $p = Product::where('last_seen_at', '<', now()->subDays($days))->whereDoesntHave('catalogOffers')->delete();
    // logs de integração: sucesso 30 dias, erro 90 dias
    $l = \App\Models\IntegrationLog::where(fn ($q) => $q->where('status', 'success')->where('created_at', '<', now()->subDays(30)))
        ->orWhere(fn ($q) => $q->where('status', 'error')->where('created_at', '<', now()->subDays(90)))->delete();
    $r = \App\Models\CollectRun::where('started_at', '<', now()->subDays(60))->delete();
    $k = \App\Models\LinkClick::withoutGlobalScopes()->where('clicked_at', '<', now()->subYear())->delete();
    $this->info("histórico {$h}, envios {$d}, ofertas {$o}, catálogo {$c}, produtos {$p}, logs {$l}, coletas {$r}, cliques {$k}");
})->purpose('Limpa dados antigos');

Artisan::command('shopee:test {keyword=fone}', function () {
    $r = ShopeeClient::platform()->productOffers(['keyword' => $this->argument('keyword'), 'sortType' => 2, 'limit' => 3]);
    foreach ($r['nodes'] ?? [] as $n) {
        $this->line("- {$n['productName']} | R$ {$n['priceMin']} | comissão " . ((float) $n['commissionRate'] * 100) . "% | {$n['productLink']}");
    }
    if (!empty($r['nodes'][0]['productLink'])) {
        $this->info('Link curto: ' . ShopeeClient::platform()->generateShortLink($r['nodes'][0]['productLink'], ['teste']));
    }
})->purpose('Testa a Shopee Open API com as credenciais da plataforma');

Artisan::command('conversions:import {--days=7} {--account=}', function (\App\Services\ConversionImporter $importer) {
    $accounts = \App\Models\Account::operational()->when($this->option('account'), fn ($q, $id) => $q->where('id', $id))->get();
    foreach ($accounts as $account) {
        $r = $importer->importShopee($account, (int) $this->option('days'));
        if ($r['imported'] || $r['error'] !== 'Shopee não conectada') {
            $this->line("{$account->name}: {$r['imported']} venda(s)" . ($r['error'] ? " — {$r['error']}" : ''));
        }
    }
})->purpose('Importa vendas/comissões da Shopee de cada cliente');

Artisan::command('offers:import {file : JSON com a lista} {--store=ml} {--source=ml_assistida} {--hours=6 : validade das ofertas}', function (\App\Services\Catalog\OfferImporter $importer, OfferMatcher $matcher) {
    $path = $this->argument('file');
    $items = json_decode((string) @file_get_contents($path), true);
    if (!is_array($items)) {
        $this->error("Arquivo inválido: {$path}");
        return 1;
    }
    $r = $importer->import($this->option('store'), $items, $this->option('source'), (int) $this->option('hours'));
    $this->info("{$r['imported']} produtos importados, {$r['new_offers']} ofertas novas, {$r['skipped']} ignorados");
    $this->info('Distribuídas para os grupos: ' . $matcher->matchPending());
})->purpose('Importa ofertas de um arquivo JSON (coleta assistida) para o catálogo');

Artisan::command('links:pregenerate {account : ID da conta} {--csv= : salvar lista em CSV}', function (\App\Services\AffiliateLinkService $links) {
    $account = \App\Models\Account::findOrFail($this->argument('account'));
    $products = Product::whereHas('store', fn ($q) => $q->where('key', 'ml'))
        ->whereHas('catalogOffers', fn ($q) => $q->live())->orderBy('id')->get();
    $r = $links->pregenerateMl($account, $products);
    $this->info("{$r['generated']} gerados, {$r['cached']} já existiam, {$r['failed']} falharam");
    foreach (array_unique($r['errors']) as $e) {
        $this->warn($e);
    }
    $rows = \App\Models\AffiliateLink::withoutGlobalScopes()->with('product')->where('account_id', $account->id)
        ->whereIn('product_id', $products->pluck('id'))->get();
    if ($csv = $this->option('csv')) {
        $fh = fopen($csv, 'w');
        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, ['Produto', 'Preço', 'Preço antigo', 'Link de afiliado', 'Link do produto'], ';');
        foreach ($rows as $l) {
            fputcsv($fh, [\App\Support\Csv::cell($l->product->title), number_format((float) $l->product->current_price, 2, ',', ''), $l->product->original_price ? number_format((float) $l->product->original_price, 2, ',', '') : '', $l->url, $l->product->url], ';');
        }
        fclose($fh);
        $this->info("CSV salvo em {$csv}");
    }
})->purpose('Gera em lote os links de afiliado do ML para as ofertas vivas do catálogo');

Artisan::command('ml:debug-page {url=https://www.mercadolivre.com.br/ofertas}', function () {
    // Baixa a página com os cookies da PLATAFORMA e salva o HTML para diagnosticar o leitor.
    $cookies = (string) ((\App\Models\Store::byKey('ml')?->platform_credentials ?? [])['cookies'] ?? '');
    $html = (new \App\Stores\MercadoLivre\MlHttp($cookies))->getHtml($this->argument('url'));
    $path = storage_path('app/ml-debug.html');
    file_put_contents($path, $html);
    $offers = (new \App\Stores\MercadoLivre\MlPageParser())->parseOfferList($html, 'debug');
    $this->info(strlen($html) . " bytes salvos em {$path} · ofertas reconhecidas: " . count($offers));
})->purpose('Diagnóstico: baixa uma página do ML e testa o leitor');

Artisan::command('whatsapp:sync-webhooks', function () {
    if (\App\Whatsapp\WhatsappApiConfig::driver() !== 'wzax') {
        $this->warn('Provedor atual não é o wZax.');
        return;
    }
    $r = app(\App\Whatsapp\WzaxGateway::class)->syncWebhooks();
    $this->info($r['skipped'] ?? "{$r['updated']} número(s) atualizados, {$r['failed']} falharam");
})->purpose('Configura o webhook do wZax em todos os números já criados');

Artisan::command('catalog:classify', function () {
    $n = 0;
    $counts = [];
    Product::query()->chunkById(500, function ($products) use (&$n, &$counts) {
        foreach ($products as $p) {
            $niches = \App\Support\Niches::classify($p->title, $p->category);
            $p->update(['niches' => $niches]);
            foreach ($niches ?: ['sem_nicho'] as $k) {
                $counts[$k] = ($counts[$k] ?? 0) + 1;
            }
            $n++;
        }
    });
    $this->info("{$n} produtos classificados");
    arsort($counts);
    foreach ($counts as $k => $c) {
        $this->line(str_pad(\App\Support\Niches::LIST[$k]['label'] ?? 'Sem nicho', 28) . $c);
    }
})->purpose('Reclassifica os nichos de todo o catálogo (após ajustar as listas de palavras)');

Artisan::command('platform:alerts', function (\App\Services\PlatformAlerts $alerts) {
    $sent = $alerts->run();
    $this->info($sent ? 'Alertas: ' . implode(', ', $sent) : 'Tudo normal.');
})->purpose('Vigia a plataforma e avisa o ADM');

/*
|--------------------------------------------------------------------------
| Agendamento
|--------------------------------------------------------------------------
*/

Schedule::command('catalog:collect shopee')->everyThirtyMinutes()->withoutOverlapping();
Schedule::command('catalog:collect ml')->cron('15,45 * * * *')->withoutOverlapping();
Schedule::command('offers:dispatch')->everyMinute()->withoutOverlapping();
Schedule::call(fn () => \Illuminate\Support\Facades\Cache::forever('scheduler:heartbeat', now()->toDateTimeString()))->everyMinute()->name('heartbeat');
Schedule::command('offers:expire')->everyFifteenMinutes();
Schedule::command('watchlist:check')->hourly()->withoutOverlapping();
Schedule::command('connections:check')->everySixHours()->withoutOverlapping();
Schedule::command('subscriptions:sweep')->hourly()->withoutOverlapping();
Schedule::command('maintenance:prune')->dailyAt('04:00');
Schedule::command('conversions:import')->everyThreeHours()->withoutOverlapping();
Schedule::command('platform:alerts')->everyFifteenMinutes()->withoutOverlapping();
