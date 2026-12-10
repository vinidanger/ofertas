<?php

namespace Database\Seeders;

use App\Billing\SubscriptionService;
use App\Models\Account;
use App\Models\MessageTemplate;
use App\Models\Plan;
use App\Models\Store;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        Store::updateOrCreate(['key' => 'shopee'], ['name' => 'Shopee', 'active' => true]);
        Store::updateOrCreate(['key' => 'ml'], ['name' => 'Mercado Livre', 'active' => true]);

        $features = fn (bool $auto, bool $reports, bool $manual) => ['auto_approve' => $auto, 'reports' => $reports, 'manual_offers' => $manual];

        $plans = [
            ['slug' => 'starter', 'name' => 'Starter', 'description' => 'Para começar com um grupo.', 'price_monthly' => 49.90, 'sort' => 1, 'trial_days' => 7,
                'limits' => ['stores' => 1, 'whatsapp_instances' => 1, 'groups' => 2, 'sends_per_day' => 100, 'templates' => 1, 'watchlist' => 20, 'members' => 1, 'features' => $features(false, false, true)]],
            ['slug' => 'pro', 'name' => 'Pro', 'description' => 'Shopee + Mercado Livre no automático.', 'price_monthly' => 99.90, 'sort' => 2, 'trial_days' => 7,
                'limits' => ['stores' => 2, 'whatsapp_instances' => 1, 'groups' => 10, 'sends_per_day' => 500, 'templates' => 5, 'watchlist' => 200, 'members' => 2, 'features' => $features(true, true, true)]],
            ['slug' => 'ultra', 'name' => 'Ultra', 'description' => 'Para quem tem vários números e grupos.', 'price_monthly' => 199.90, 'sort' => 3, 'trial_days' => 7,
                'limits' => ['stores' => 2, 'whatsapp_instances' => 3, 'groups' => 50, 'sends_per_day' => 2000, 'templates' => null, 'watchlist' => 1000, 'members' => 5, 'features' => $features(true, true, true)]],
            ['slug' => 'vitalicio', 'name' => 'Vitalício', 'description' => 'Plano interno, sem limites.', 'price_monthly' => 0, 'sort' => 99, 'trial_days' => 0, 'is_public' => false,
                'limits' => ['stores' => null, 'whatsapp_instances' => null, 'groups' => null, 'sends_per_day' => null, 'templates' => null, 'watchlist' => null, 'members' => null, 'features' => $features(true, true, true)]],
        ];
        foreach ($plans as $p) {
            Plan::updateOrCreate(['slug' => $p['slug']], $p + ['is_public' => true, 'is_active' => true]);
        }

        $this->call(MessageTemplateSeeder::class);

        // Super admin + a própria conta de cliente com plano vitalício
        $email = config('ofertas.admin.email');
        $password = config('ofertas.admin.password') ?: Str::password(16, symbols: false);
        $admin = User::where('email', $email)->first();
        if (!$admin) {
            $admin = User::create([
                'name' => config('ofertas.admin.name'),
                'email' => $email,
                'password' => $password,
                'is_super_admin' => true,
            ]);
            if (!config('ofertas.admin.password')) {
                $this->writeEnv('ADMIN_PASSWORD', $password);
                $this->command?->warn("Senha do ADM gerada e gravada no .env (ADMIN_PASSWORD).");
            }
        }

        if (!$admin->accounts()->exists()) {
            $account = Account::create(['name' => 'Minha conta', 'owner_user_id' => $admin->id, 'status' => Account::STATUS_ACTIVE]);
            $account->users()->attach($admin->id, ['role' => 'owner']);
            $admin->update(['current_account_id' => $account->id]);
            app(SubscriptionService::class)->grantLifetime($account, Plan::where('slug', 'vitalicio')->first());
        }
    }

    protected function writeEnv(string $key, string $value): void
    {
        $path = base_path('.env');
        if (!is_file($path)) {
            return;
        }
        $env = file_get_contents($path);
        $line = "{$key}={$value}";
        $env = preg_match("/^{$key}=.*$/m", $env) ? preg_replace("/^{$key}=.*$/m", $line, $env) : $env . "\n{$line}\n";
        file_put_contents($path, $env);
    }
}
