<?php

namespace App\Whatsapp;

/**
 * Normaliza o QR Code que a API devolve. Pode vir de 3 jeitos:
 *  - imagem pronta (data:image/... ou URL http)   → usa direto;
 *  - PNG em base64 (começa com "iVBORw0KGgo")      → vira data URI;
 *  - TEXTO de pareamento do WhatsApp (ex.: "2@abc...,xyz=,...")
 *    → devolve "qrtext:<texto>" e o navegador desenha o QR.
 * (O wZax devolve o texto de pareamento, apesar de a documentação falar em base64.)
 */
class QrValue
{
    public const TEXT_PREFIX = 'qrtext:';

    public static function normalize(mixed $raw): ?string
    {
        if (!is_string($raw) || trim($raw) === '') {
            return null;
        }
        $raw = trim($raw);
        if (str_starts_with($raw, 'data:')) {
            return $raw;
        }
        // URL de imagem → usa direto; link do WhatsApp (wa.me/settings/linked_devices#...) é o CONTEÚDO do QR
        if (preg_match('~^https?://~i', $raw) && !self::isWhatsappPairingLink($raw)) {
            return $raw;
        }
        if (self::isBase64Image($raw)) {
            return 'data:image/png;base64,' . $raw;
        }
        return self::TEXT_PREFIX . $raw;
    }

    /** Formato novo do QR do WhatsApp: um link wa.me com os dados de pareamento depois do "#". */
    public static function isWhatsappPairingLink(string $raw): bool
    {
        $host = strtolower((string) parse_url($raw, PHP_URL_HOST));
        return $host === 'wa.me' || str_ends_with($host, '.whatsapp.com') || str_contains($raw, 'linked_devices') || str_contains($raw, ',');
    }

    public static function isBase64Image(string $raw): bool
    {
        // PNG, JPEG ou GIF em base64; texto de pareamento tem vírgulas e "@"
        if (!preg_match('~^(iVBORw0KGgo|/9j/|R0lGOD)~', $raw) || preg_match('~[,@\s]~', $raw)) {
            return false;
        }
        return base64_decode($raw, true) !== false;
    }
}
