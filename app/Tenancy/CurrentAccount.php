<?php

namespace App\Tenancy;

use App\Models\Account;

/**
 * Guarda a conta (tenant) atual da requisição/job.
 * - Painel do cliente (/app): definida pelo middleware ResolveAccount.
 * - Jobs: definida explicitamente com CurrentAccount::run($account, fn).
 * - Painel ADM: bypass() libera ver todas as contas.
 */
class CurrentAccount
{
    protected static ?Account $account = null;
    protected static bool $bypass = false;

    public static function set(?Account $account): void
    {
        static::$account = $account;
    }

    public static function get(): ?Account
    {
        return static::$account;
    }

    public static function id(): ?int
    {
        return static::$account?->id;
    }

    public static function bypass(bool $value = true): void
    {
        static::$bypass = $value;
    }

    public static function isBypassed(): bool
    {
        return static::$bypass;
    }

    public static function forget(): void
    {
        static::$account = null;
        static::$bypass = false;
    }

    /** Executa um callback no contexto de uma conta e restaura o anterior. */
    public static function run(Account $account, callable $callback): mixed
    {
        $prevAccount = static::$account;
        $prevBypass = static::$bypass;
        static::$account = $account;
        static::$bypass = false;
        try {
            return $callback($account);
        } finally {
            static::$account = $prevAccount;
            static::$bypass = $prevBypass;
        }
    }
}
