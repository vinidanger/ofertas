<?php

namespace App\Models;

use App\Tenancy\BelongsToAccount;
use Illuminate\Database\Eloquent\Model;

class MessageTemplate extends Model
{
    use BelongsToAccount;

    /** Inclui registros globais (account_id NULL) no escopo da conta. */
    public bool $includeGlobalRows = true;

    protected $fillable = ['account_id', 'name', 'body', 'active'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public const DEFAULT_BODY = "🔥 *{titulo}*\n\n{preco_de_linha}💸 Por: *R$ {preco}* 🔥\n{off_linha}{economia_linha}\n🛒 *Compre aqui:*\n{link}";

    public const PLACEHOLDERS = [
        '{titulo}' => 'Título do produto',
        '{preco}' => 'Preço atual (ex.: 229,90)',
        '{preco_de}' => 'Preço antigo (pode ficar vazio)',
        '{desconto}' => 'Desconto em % (ex.: 43)',
        '{nota}' => 'Nota do produto',
        '{vendas}' => 'Quantidade vendida',
        '{loja}' => 'Nome da loja',
        '{na_loja}' => '"no Mercado Livre" / "na Shopee"',
        '{link}' => 'Link de afiliado',
        '{preco_de_linha}' => 'Linha "De: R$ X ❌" riscada (só aparece se houver)',
        '{off_linha}' => 'Linha "📉 43% OFF" (só aparece se houver desconto)',
        '{desconto_linha}' => 'Texto " (-43%)" (só aparece se houver)',
        '{nota_linha}' => 'Linha "⭐ 4.8 | 5 mil vendidos" (só se houver)',
        '{economia}' => 'Quanto economiza (ex.: 170,10; vazio se não houver preço antigo)',
        '{economia_linha}' => 'Linha "💰 Você economiza R$ 170,10" (só se houver)',
    ];

    public function isGlobal(): bool
    {
        return $this->account_id === null;
    }
}
