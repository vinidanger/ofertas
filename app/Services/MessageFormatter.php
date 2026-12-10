<?php

namespace App\Services;

use App\Models\AccountOffer;
use App\Models\Group;
use App\Models\MessageTemplate;
use App\Models\Product;

class MessageFormatter
{
    public function render(string $template, Product $product, float $price, ?float $reference, float $discount, string $link): string
    {
        $money = fn (?float $v) => $v ? number_format($v, 2, ',', '.') : '';
        $sales = $product->sales_count ? $this->compactNumber($product->sales_count) : '';
        $rating = $product->rating ? number_format((float) $product->rating, 1, ',', '') : '';

        $notaParts = [];
        if ($rating) {
            $notaParts[] = "⭐ {$rating}";
        }
        if ($sales) {
            $notaParts[] = "{$sales} vendidos";
        }

        $saving = $reference && $reference > $price ? round($reference - $price, 2) : null;

        $vars = [
            '{economia}' => $saving ? $money($saving) : '',
            '{economia_linha}' => $saving && $saving >= 1 ? '💰 Você economiza *R$ ' . $money($saving) . "*\n" : '',
            '{off_linha}' => $discount >= 1 ? '📉 *' . (int) round($discount) . "% OFF*\n" : '',
            '{titulo}' => $this->shortTitle($product->title),
            '{preco}' => $money($price),
            '{preco_de}' => $reference && $reference > $price ? $money($reference) : '',
            '{desconto}' => $discount > 0 ? (string) (int) round($discount) : '',
            '{nota}' => $rating,
            '{vendas}' => $sales,
            '{loja}' => $product->store->name,
            '{na_loja}' => match ($product->store->key ?? null) { 'ml' => 'no Mercado Livre', 'shopee' => 'na Shopee', default => 'em ' . $product->store->name },
            '{link}' => $link,
            '{preco_de_linha}' => $reference && $reference > $price ? 'De: ~R$ ' . $money($reference) . "~ ❌\n" : '',
            '{desconto_linha}' => $discount >= 1 ? ' (-' . (int) round($discount) . '%)' : '',
            '{nota_linha}' => $notaParts ? implode(' | ', $notaParts) . "\n" : '',
        ];
        $text = strtr($template, $vars);
        // segurança: campo desconhecido/antigo nunca aparece cru ("{off_linha}") para o grupo
        $text = preg_replace('/\{[a-z_]+\}/u', '', $text);
        // remove linhas vazias repetidas
        return trim(preg_replace("/\n{3,}/", "\n\n", $text));
    }

    public function forOffer(AccountOffer $offer, Group $group, string $link): string
    {
        if ($offer->caption) {
            return str_replace('{link}', $link, $offer->caption);
        }
        $template = $this->pickTemplate($group);

        return $this->render($template, $offer->product, (float) $offer->price, $offer->reference_price ? (float) $offer->reference_price : null, (float) $offer->discount_pct, $link);
    }

    protected function shortTitle(string $title, int $max = 70): string
    {
        $title = trim(preg_replace('/\s+/', ' ', $title));
        if (mb_strlen($title) <= $max) {
            return $title;
        }
        // corta na última palavra inteira e tira conectores/pontuação soltos no fim
        $cut = mb_substr($title, 0, $max);
        $space = mb_strrpos($cut, ' ');
        $cut = $space ? mb_substr($cut, 0, $space) : $cut;
        $cut = preg_replace('/(\s+(de|da|do|das|dos|com|para|e|em|ou|\/|\||-|\+))+$/iu', '', $cut);
        return rtrim($cut, " ,;:/|-+") . '…';
    }

    protected function compactNumber(int $n): string
    {
        if ($n >= 1000) {
            $v = $n / 1000;
            return '+' . ($v >= 10 ? (int) $v : rtrim(rtrim(number_format($v, 1, ',', ''), '0'), ',')) . ' mil';
        }
        return (string) $n;
    }

    /**
     * Modelo da mensagem: rodízio entre os modelos escolhidos no grupo; senão o modelo fixo;
     * senão (com rodízio ligado no antiban) alterna entre os modelos ativos da conta + o padrão.
     */
    public function pickTemplate(Group $group): string
    {
        $visible = fn ($q) => $q->where('account_id', $group->account_id)->orWhereNull('account_id');

        // 1) rodízio escolhido no grupo
        $ids = array_filter((array) $group->template_ids);
        if ($ids) {
            $pool = MessageTemplate::withoutGlobalScopes()->whereIn('id', $ids)->where('active', true)->where($visible)->pluck('body', 'id')->all();
            if ($pool) {
                return $this->pickFromPool($group, $pool);
            }
        }
        // 2) modelo fixo do grupo
        if ($group->template?->body) {
            return $group->template->body;
        }
        $default = MessageTemplate::withoutGlobalScopes()->whereNull('account_id')->where('active', true)->orderBy('id')->value('body') ?? MessageTemplate::DEFAULT_BODY;
        // 3) rodízio automático (antiban): modelos da plataforma + modelos do cliente
        if (app(\App\Whatsapp\AntibanPolicy::class)->config()['rotate_templates'] ?? false) {
            $pool = MessageTemplate::withoutGlobalScopes()->where('active', true)->where($visible)->pluck('body', 'id')->all();
            if (count($pool) > 1) {
                return $this->pickFromPool($group, $pool);
            }
        }
        return $default;
    }

    /** Sorteia um modelo diferente do último usado no grupo (evita duas mensagens seguidas iguais). */
    protected function pickFromPool(Group $group, array $pool): string
    {
        $key = "tpl-last:{$group->id}";
        $last = \Illuminate\Support\Facades\Cache::get($key);
        $candidates = count($pool) > 1 ? array_diff_key($pool, [$last => true]) : $pool;
        $id = array_rand($candidates);
        \Illuminate\Support\Facades\Cache::put($key, $id, now()->addDays(7));
        return $candidates[$id];
    }
}
