<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\App;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\PublicController;
use App\Http\Controllers\Webhooks\MercadoPagoWebhookController;
use Illuminate\Support\Facades\Route;

/* Público */
Route::get('/', [PublicController::class, 'home'])->name('home');
Route::get('/planos', [PublicController::class, 'pricing'])->name('pricing');
Route::view('/termos', 'public.terms')->name('terms');
Route::view('/privacidade', 'public.privacy')->name('privacy');

Route::middleware('guest')->group(function () {
    Route::get('/entrar', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/entrar', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::get('/cadastro', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/cadastro', [AuthController::class, 'register'])->middleware('throttle:5,1');
    Route::get('/esqueci-senha', [\App\Http\Controllers\PasswordResetController::class, 'showForgot'])->name('password.request');
    Route::post('/esqueci-senha', [\App\Http\Controllers\PasswordResetController::class, 'sendLink'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/redefinir-senha/{token}', [\App\Http\Controllers\PasswordResetController::class, 'showReset'])->name('password.reset');
    Route::post('/redefinir-senha', [\App\Http\Controllers\PasswordResetController::class, 'reset'])->middleware('throttle:10,1')->name('password.update');
});
Route::post('/sair', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

/* Link rastreável (cliques) */
Route::get('/r/{code}', \App\Http\Controllers\TrackController::class)->where('code', '[A-Za-z0-9]{4,12}')->middleware('throttle:120,1')->name('track.redirect');

/* Webhooks */
Route::post('/webhooks/mercadopago', MercadoPagoWebhookController::class)->name('webhooks.mercadopago');
Route::post('/webhooks/wzax/{secret}', \App\Http\Controllers\Webhooks\WzaxWebhookController::class)->middleware('throttle:600,1')->name('webhooks.wzax');

/* Painel do cliente */
Route::prefix('app')->name('app.')->middleware(['auth', 'account'])->group(function () {
    Route::get('/', [App\DashboardController::class, 'index'])->name('dashboard');

    Route::get('/conexoes', [App\ConnectionController::class, 'index'])->name('connections.index');
    Route::post('/conexoes/{store:key}', [App\ConnectionController::class, 'update'])->name('connections.update');
    Route::post('/conexoes/{store:key}/testar', [App\ConnectionController::class, 'test'])->name('connections.test');
    Route::delete('/conexoes/{store:key}', [App\ConnectionController::class, 'destroy'])->name('connections.destroy');

    Route::get('/whatsapp', [App\WhatsappController::class, 'index'])->name('whatsapp.index');
    Route::post('/whatsapp', [App\WhatsappController::class, 'store'])->name('whatsapp.store');
    Route::get('/whatsapp/{instance}/qr', [App\WhatsappController::class, 'qr'])->name('whatsapp.qr');
    Route::post('/whatsapp/{instance}/status', [App\WhatsappController::class, 'status'])->name('whatsapp.status');
    Route::get('/whatsapp/{instance}/grupos', [App\WhatsappController::class, 'groups'])->name('whatsapp.groups');
    Route::delete('/whatsapp/{instance}', [App\WhatsappController::class, 'destroy'])->name('whatsapp.destroy');
    Route::post('/whatsapp/{instance}/retomar', [App\WhatsappController::class, 'resume'])->name('whatsapp.resume');

    Route::resource('grupos', App\GroupController::class)->except('show')->parameters(['grupos' => 'group'])->names('groups');
    Route::post('/grupos/{group}/teste', [App\GroupController::class, 'test'])->name('groups.test');
    Route::post('/grupos/{group}/verificar-numeros', [App\GroupController::class, 'verify'])->middleware('throttle:10,1')->name('groups.verify');

    Route::get('/ofertas', [App\OfferController::class, 'index'])->name('offers.index');
    Route::post('/ofertas/manual', [App\OfferController::class, 'manual'])->name('offers.manual');
    Route::post('/ofertas/lote', [App\OfferController::class, 'bulk'])->name('offers.bulk');
    Route::get('/ofertas/{offer}', [App\OfferController::class, 'show'])->whereNumber('offer')->name('offers.show');
    Route::put('/ofertas/{offer}', [App\OfferController::class, 'update'])->name('offers.update');
    Route::post('/ofertas/{offer}/enviar', [App\OfferController::class, 'sendNow'])->name('offers.send');

    Route::get('/watchlist', [App\WatchlistController::class, 'index'])->name('watchlist.index');
    Route::post('/watchlist', [App\WatchlistController::class, 'store'])->name('watchlist.store');
    Route::put('/watchlist/{item}', [App\WatchlistController::class, 'update'])->name('watchlist.update');
    Route::delete('/watchlist/{item}', [App\WatchlistController::class, 'destroy'])->name('watchlist.destroy');

    Route::resource('templates', App\TemplateController::class)->except('show');
    Route::post('/templates/preview', [App\TemplateController::class, 'preview'])->name('templates.preview');

    Route::get('/relatorios', [App\ReportController::class, 'index'])->name('reports.index');
    Route::get('/relatorios/exportar/{type}', [App\ReportController::class, 'export'])->whereIn('type', ['envios', 'cliques', 'vendas'])->name('reports.export');
    Route::post('/relatorios/vendas/atualizar', [App\ReportController::class, 'syncConversions'])->middleware('throttle:6,1')->name('reports.sync');
    Route::get('/historico', [App\HistoryController::class, 'index'])->name('history.index');
    Route::get('/historico/integracao/{log}', [App\HistoryController::class, 'integration'])->name('history.integration');
    Route::redirect('/logs', '/app/historico?aba=avisos')->name('logs.index');

    Route::get('/assinatura', [App\BillingController::class, 'index'])->name('billing.index');
    Route::post('/assinatura/checkout', [App\BillingController::class, 'checkout'])->name('billing.checkout');
    Route::get('/assinatura/fatura/{invoice}', [App\BillingController::class, 'invoice'])->name('billing.invoice');
    Route::post('/assinatura/plano', [App\BillingController::class, 'changePlan'])->name('billing.plan');
    Route::post('/assinatura/cancelar', [App\BillingController::class, 'cancel'])->name('billing.cancel');

    Route::get('/conta', [App\ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/conta', [App\ProfileController::class, 'update'])->name('profile.update');
});

/* Painel ADM */
Route::prefix('admin')->name('admin.')->middleware(['auth', 'superadmin'])->group(function () {
    Route::get('/', [Admin\DashboardController::class, 'index'])->name('dashboard');

    Route::get('/clientes', [Admin\AccountController::class, 'index'])->name('accounts.index');
    Route::get('/clientes/{account}', [Admin\AccountController::class, 'show'])->name('accounts.show');
    Route::post('/clientes/{account}/status', [Admin\AccountController::class, 'status'])->name('accounts.status');
    Route::post('/clientes/{account}/plano', [Admin\AccountController::class, 'plan'])->name('accounts.plan');
    Route::post('/clientes/{account}/vitalicio', [Admin\AccountController::class, 'lifetime'])->name('accounts.lifetime');
    Route::post('/clientes/{account}/dias', [Admin\AccountController::class, 'addDays'])->name('accounts.days');
    Route::post('/clientes/{account}/entrar', [Admin\AccountController::class, 'impersonate'])->name('accounts.impersonate');
    Route::post('/faturas/{invoice}/pagar', [Admin\InvoiceController::class, 'markPaid'])->name('invoices.paid');
    Route::post('/faturas/{invoice}/cancelar', [Admin\InvoiceController::class, 'cancel'])->name('invoices.cancel');
    Route::get('/faturas', [Admin\InvoiceController::class, 'index'])->name('invoices.index');

    Route::resource('planos', Admin\PlanController::class)->except('show')->parameters(['planos' => 'plan'])->names('plans');
    Route::resource('cupons', Admin\CouponController::class)->except('show')->parameters(['cupons' => 'coupon'])->names('coupons');
    Route::resource('avisos', Admin\AnnouncementController::class)->except('show')->parameters(['avisos' => 'announcement'])->names('announcements');

    Route::get('/saude', [Admin\HealthController::class, 'index'])->name('health.index');
    Route::post('/saude/{store:key}/coletar', [Admin\HealthController::class, 'collect'])->name('health.collect');
    Route::post('/saude/{store:key}/credenciais', [Admin\HealthController::class, 'credentials'])->name('health.credentials');
    Route::post('/ml/api', [Admin\MlApiController::class, 'save'])->name('ml.save');
    Route::post('/ml/conectar', [Admin\MlApiController::class, 'connect'])->name('ml.connect');
    Route::get('/ml/callback', [Admin\MlApiController::class, 'callback'])->name('ml.callback');
    Route::post('/ml/colar-retorno', [Admin\MlApiController::class, 'paste'])->name('ml.paste');
    Route::post('/ml/testar', [Admin\MlApiController::class, 'test'])->name('ml.test');
    Route::delete('/ml/conexao', [Admin\MlApiController::class, 'disconnect'])->name('ml.disconnect');

    Route::get('/api-whatsapp', [Admin\WhatsappApiController::class, 'edit'])->name('whatsapp-api.edit');
    Route::put('/api-whatsapp', [Admin\WhatsappApiController::class, 'update'])->name('whatsapp-api.update');
    Route::post('/api-whatsapp/testar', [Admin\WhatsappApiController::class, 'test'])->name('whatsapp-api.test');
    Route::put('/api-whatsapp/antiban', [Admin\WhatsappApiController::class, 'antiban'])->name('whatsapp-api.antiban');
    Route::put('/api-whatsapp/wzax', [Admin\WhatsappApiController::class, 'wzax'])->name('whatsapp-api.wzax');
    Route::put('/api-whatsapp/provedor', [Admin\WhatsappApiController::class, 'driver'])->name('whatsapp-api.driver');

    Route::get('/marca', [Admin\BrandController::class, 'edit'])->name('brand.edit');
    Route::put('/marca', [Admin\BrandController::class, 'update'])->name('brand.update');
    Route::get('/configuracoes', [Admin\SettingsController::class, 'edit'])->name('settings.edit');
    Route::put('/configuracoes', [Admin\SettingsController::class, 'update'])->name('settings.update');
    Route::get('/auditoria', [Admin\AuditController::class, 'index'])->name('audit.index');

    Route::get('/relatorios', [Admin\ReportController::class, 'index'])->name('reports.index');
    Route::get('/relatorios/exportar/{type}', [Admin\ReportController::class, 'export'])->whereIn('type', ['clientes', 'faturas'])->name('reports.export');

    Route::get('/logs', [Admin\IntegrationLogController::class, 'index'])->name('logs.index');
    Route::get('/logs/{log}', [Admin\IntegrationLogController::class, 'show'])->name('logs.show');

    Route::get('/sistema', [Admin\SystemController::class, 'index'])->name('system.index');
    Route::post('/sistema/alertas', [Admin\SystemController::class, 'runAlerts'])->name('system.alerts');
    Route::post('/sistema/tarefas/{uuid}/repetir', [Admin\SystemController::class, 'retry'])->name('system.retry');
    Route::delete('/sistema/tarefas/{uuid}', [Admin\SystemController::class, 'forget'])->name('system.forget');
});

Route::post('/admin/sair-da-conta', [Admin\AccountController::class, 'stopImpersonating'])->middleware('auth')->name('admin.impersonate.stop');
