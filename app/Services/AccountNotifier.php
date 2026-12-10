<?php

namespace App\Services;

use App\Contracts\WhatsappGateway;
use App\Models\Account;
use App\Models\AccountLog;
use App\Whatsapp\WhatsappApiConfig;
use Illuminate\Support\Facades\Cache;

/**
 * Avisa o cliente: grava no log da conta (painel) e, se a plataforma tiver um
 * número de avisos configurado, manda WhatsApp para o celular do dono.
 */
class AccountNotifier
{
    public function __construct(protected WhatsappGateway $whatsapp)
    {
    }

    /**
     * @param string|null $throttleKey evita repetir o mesmo aviso (ex.: cookie expirado) por 12h
     */
    public function notify(Account $account, string $title, string $message, string $level = 'info', ?string $throttleKey = null): void
    {
        if ($throttleKey) {
            $key = "notify:{$account->id}:{$throttleKey}";
            if (Cache::has($key)) {
                return;
            }
            Cache::put($key, 1, now()->addHours(12));
        }

        AccountLog::write($account->id, $level, 'aviso', "{$title}: {$message}");

        $instance = (string) WhatsappApiConfig::value('notify_instance', '');
        $phone = preg_replace('/\D/', '', (string) $account->owner?->phone);
        if ($instance === '' || strlen($phone) < 10) {
            return;
        }
        if (strlen($phone) <= 11) {
            $phone = '55' . $phone;
        }
        $chat = str_replace('{phone}', $phone, (string) WhatsappApiConfig::value('notify_chat_format', '{phone}'));
        try {
            $this->whatsapp->sendText($instance, $chat, "*{$title}*\n{$message}\n\n— " . config('app.name'));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
