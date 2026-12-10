<?php

namespace App\Providers;

use App\Billing\MercadoPagoGateway;
use App\Contracts\BillingGateway;
use App\Contracts\WhatsappGateway;
use App\Models\Announcement;
use App\Stores\StoreRegistry;
use App\Tenancy\CurrentAccount;
use App\Whatsapp\HttpWhatsappGateway;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(StoreRegistry::class);
        // wZax é o padrão; "API própria" usa o driver genérico configurável
        $this->app->bind(WhatsappGateway::class, fn ($app) => \App\Whatsapp\WhatsappApiConfig::driver() === 'custom'
            ? $app->make(HttpWhatsappGateway::class)
            : $app->make(\App\Whatsapp\WzaxGateway::class));
        $this->app->bind(BillingGateway::class, MercadoPagoGateway::class);
    }

    /** SMTP configurado no painel (ADM → Configurações) tem prioridade sobre o .env. */
    protected function applyMailSettings(): void
    {
        try {
            $host = \App\Support\Settings::get('mail.host');
        } catch (\Throwable) {
            return; // banco ainda não migrado
        }
        if (!$host) {
            return;
        }
        $get = fn ($k) => \App\Support\Settings::get('mail.' . $k);
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => $host,
            'mail.mailers.smtp.port' => (int) ($get('port') ?: 587),
            'mail.mailers.smtp.encryption' => $get('encryption') ?: null,
            'mail.mailers.smtp.scheme' => $get('encryption') === 'ssl' ? 'smtps' : null,
            'mail.mailers.smtp.username' => $get('username'),
            'mail.mailers.smtp.password' => $get('password'),
            'mail.from.address' => $get('from_address') ?: config('mail.from.address'),
            'mail.from.name' => config('app.name'),
        ]);
    }

    public function boot(): void
    {
        Paginator::useBootstrapFive();
        try {
            if ($name = \App\Support\Brand::get('name')) {
                config(['app.name' => $name]);
            }
        } catch (\Throwable) {
            // banco ainda não migrado
        }
        $this->applyMailSettings();

        View::composer('layouts.app', function ($view) {
            $view->with('currentAccount', CurrentAccount::get());
            try {
                $view->with('announcements', Announcement::current()->latest()->get());
            } catch (\Throwable) {
                $view->with('announcements', collect());
            }
        });
    }
}
