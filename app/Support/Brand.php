<?php

namespace App\Support;

use App\Models\PlatformSetting;

/**
 * Identidade visual configurável no ADM (ADM → Marca e landing).
 * Tudo em platform_settings com prefixo "brand_"; sem valor, cai no padrão.
 */
class Brand
{
    public const DEFAULT_ACCENT = '#e8590c';

    /** Textos editáveis da landing: chave => [rótulo, padrão, linhas] */
    public const TEXTS = [
        'hero_badge' => ['Selo acima do título', 'Para afiliados Shopee e Mercado Livre', 1],
        'hero_title' => ['Título principal', 'Seu grupo de ofertas no piloto automático.', 2],
        'hero_highlight' => ['Trecho do título em destaque (precisa existir no título)', 'piloto automático', 1],
        'hero_subtitle' => ['Subtítulo', 'A gente encontra as promoções de verdade, gera o seu link de afiliado e posta no seu grupo de WhatsApp nos horários que você escolher. Você acompanha cliques, vendas e comissões num painel só.', 3],
        'cta_label' => ['Texto do botão principal', 'Testar grátis', 1],
        'final_title' => ['Título da chamada final', 'Seu grupo trabalhando enquanto você descansa.', 2],
        'final_text' => ['Texto da chamada final', 'Configure em poucos minutos. Cancele quando quiser.', 2],
        'footer_text' => ['Texto do rodapé', 'Automação de ofertas com link de afiliado para grupos de WhatsApp. Não somos afiliados à Shopee, ao Mercado Livre nem ao WhatsApp.', 3],
    ];

    /** Dados jurídicos usados nos termos e na política de privacidade: chave => [rótulo, dica] */
    public const LEGAL = [
        'legal_name' => ['Razão social (ou nome completo, se pessoa física)', 'Ex.: Fulano Tecnologia LTDA'],
        'legal_document' => ['CNPJ (ou CPF)', 'Ex.: 00.000.000/0001-00'],
        'legal_address' => ['Endereço completo', 'Rua, número, bairro, cidade/UF, CEP'],
        'legal_email' => ['E-mail de contato e do encarregado de dados (LGPD)', 'Ex.: privacidade@seudominio.com.br'],
        'legal_forum' => ['Foro (cidade/UF da sede)', 'Ex.: São Paulo/SP'],
        'legal_updated' => ['Data da última atualização dos documentos', 'Ex.: 10/12/2026'],
    ];

    public const THEMES = ['auto' => 'Automático (segue o aparelho)', 'light' => 'Claro', 'dark' => 'Escuro'];

    public static function get(string $key, mixed $default = null): mixed
    {
        return PlatformSetting::getValue('brand_' . $key, $default);
    }

    public static function name(): string
    {
        return (string) (self::get('name') ?: config('app.name'));
    }

    public static function text(string $key): string
    {
        return (string) (self::get($key) ?: (self::TEXTS[$key][1] ?? ''));
    }

    /** Título com o trecho de destaque envolvido em <span class="hl"> (texto escapado). */
    public static function legal(string $key): string
    {
        return trim((string) self::get($key));
    }

    public static function heroTitleHtml(): string
    {
        $title = e(self::text('hero_title'));
        $hl = trim(self::text('hero_highlight'));
        if ($hl !== '' && str_contains($title, e($hl))) {
            return preg_replace('/' . preg_quote(e($hl), '/') . '/', '<span class="hl">' . e($hl) . '</span>', $title, 1);
        }
        return $title;
    }

    public static function logoUrl(): ?string
    {
        $path = self::get('logo');
        return $path ? asset($path) : null;
    }

    /** Logo para fundo escuro (opcional); sem ela, usa a normal. */
    public static function logoDarkUrl(): ?string
    {
        $path = self::get('logo_dark');
        return $path ? asset($path) : self::logoUrl();
    }

    public static function faviconUrl(): ?string
    {
        $path = self::get('favicon') ?: self::get('logo');
        return $path ? asset($path) : null;
    }

    public static function showName(): bool
    {
        // com logo, o nome ao lado é opcional; sem logo, o nome é a marca
        return !self::logoUrl() || self::get('show_name', '1') === '1';
    }

    public static function theme(): string
    {
        $t = (string) self::get('theme', 'auto');
        return array_key_exists($t, self::THEMES) ? $t : 'auto';
    }

    public static function accent(): string
    {
        $c = (string) self::get('accent', self::DEFAULT_ACCENT);
        return self::validHex($c) ? strtolower($c) : self::DEFAULT_ACCENT;
    }

    public static function validHex(string $c): bool
    {
        return (bool) preg_match('/^#[0-9a-f]{6}$/i', $c);
    }

    /** Variáveis CSS da cor de destaque (painel e landing). */
    public static function cssVars(): string
    {
        $accent = self::accent();
        [$r, $g, $b] = self::rgb($accent);
        $dark = self::mix($accent, '#000000', .18);
        $soft = self::mix($accent, '#ffffff', .9);
        // texto sobre a cor: preto se a cor for clara (ex.: amarelo), branco se escura
        $on = (0.299 * $r + 0.587 * $g + 0.114 * $b) > 165 ? '#111111' : '#ffffff';
        return ":root{--accent:{$accent};--accent-dark:{$dark};--accent-soft:{$soft};--accent-rgb:{$r},{$g},{$b};--on-accent:{$on}}";
    }

    public static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');
        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }

    public static function mix(string $a, string $b, float $t): string
    {
        $x = self::rgb($a);
        $y = self::rgb($b);
        $out = '#';
        foreach ([0, 1, 2] as $i) {
            $out .= str_pad(dechex((int) round($x[$i] + ($y[$i] - $x[$i]) * $t)), 2, '0', STR_PAD_LEFT);
        }
        return $out;
    }
}
