<?php

namespace App\Services\Logging;

use App\Models\AccountLog;
use App\Tenancy\CurrentAccount;

/**
 * Registro de atividades feitas por pessoas no painel do cliente
 * (quem conectou loja, editou grupo, aprovou ofertas, trocou plano...).
 * Quando o ADM está "dentro" da conta, o registro indica isso.
 */
class Activity
{
    public static function log(string $message, string $context = 'atividade'): void
    {
        $account = CurrentAccount::get();
        if (!$account) {
            return;
        }
        if (session('impersonate_account_id')) {
            $message = '[ADM] ' . $message;
        }
        try {
            AccountLog::withoutGlobalScopes()->create([
                'account_id' => $account->id,
                'user_id' => auth()->id(),
                'level' => 'info',
                'context' => $context,
                'message' => mb_substr($message, 0, 2000),
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
