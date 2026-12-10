<?php

namespace Database\Seeders;

use App\Models\MessageTemplate;
use Illuminate\Database\Seeder;

/**
 * Modelos de mensagem da PLATAFORMA (account_id NULL), visíveis para todos os clientes.
 * Estruturas e tons diferentes de propósito: o rodízio automático alterna entre eles
 * e nunca repete o mesmo modelo duas vezes seguidas no mesmo grupo (antiban).
 *
 * Regras de escrita: chamada curta de conversão no fim, sem prometer o que não sabemos
 * (ex.: "últimas unidades", "acaba hoje"), e sempre com {link}.
 */
class MessageTemplateSeeder extends Seeder
{
    public const TEMPLATES = [
        'Padrão' => MessageTemplate::DEFAULT_BODY,

        'Achadinho do dia' => "👀 *ACHADINHO DO DIA*\n\n🛍️ {titulo}\n\n{preco_de_linha}✅ Por: *R\$ {preco}*{desconto_linha}\n{nota_linha}\n🛒 {link}",

        'Direto ao ponto' => "💥 *{titulo}*\n\n{preco_de_linha}💸 *R\$ {preco}*{desconto_linha}\n\n👉 {link}",

        'Conversa' => "Gente, olha esse preço 😱\n\n{titulo}\n\n{preco_de_linha}💸 Por: *R\$ {preco}* 🔥 {na_loja}\n\n🛒 Corre: {link}",

        'Economia em destaque' => "💰 *BAIXOU O PREÇO!*\n\n{titulo}\n\n{preco_de_linha}✅ Por: *R\$ {preco}*\n{off_linha}{economia_linha}\n🛒 {link}",

        'Vitrine' => "🏷️ *{loja}*\n\n{titulo}\n\n{preco_de_linha}🔥 Por: *R\$ {preco}*{desconto_linha}\n{nota_linha}\n🛍️ *Compre aqui:*\n{link}",

        'Em alta' => "⚡ *PREÇO DE OFERTA*\n\n{titulo}\n\n{preco_de_linha}💸 Por: *R\$ {preco}* 🔥\n{off_linha}\n👉 {link}",
    ];

    public function run(): void
    {
        foreach (self::TEMPLATES as $name => $body) {
            MessageTemplate::withoutGlobalScopes()->updateOrCreate(
                ['account_id' => null, 'name' => $name],
                ['body' => $body, 'active' => true]
            );
        }
    }
}
