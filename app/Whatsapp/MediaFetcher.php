<?php

namespace App\Whatsapp;

use App\Services\Logging\IntegrationLogger;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Baixa a imagem do produto e devolve em base64 (para APIs que não aceitam URL, como o wZax).
 * Converte webp/png/gif para JPEG — formato que o WhatsApp exibe como foto em todo aparelho.
 */
class MediaFetcher
{
    protected const MAX_BYTES = 5 * 1024 * 1024;

    /** @return array{data: string, mimetype: string}|null */
    public function imageAsBase64(string $url): ?array
    {
        if (!preg_match('~^https?://~i', $url)) {
            return null;
        }
        // mesma foto para vários grupos: guarda 1h para não baixar de novo
        return Cache::remember('media:' . sha1($url), now()->addHour(), function () use ($url) {
            $log = IntegrationLogger::begin('whatsapp', 'fetch_image', $url);
            try {
                $response = Http::timeout(20)->withHeaders(['User-Agent' => 'Mozilla/5.0'])->get($url);
            } catch (\Throwable $e) {
                $log->fail('Não baixou a imagem: ' . $e->getMessage());
                return null;
            }
            $bytes = $response->body();
            if (!$response->successful() || $bytes === '' || strlen($bytes) > self::MAX_BYTES) {
                $log->fail('Imagem indisponível ou grande demais (HTTP ' . $response->status() . ', ' . strlen($bytes) . ' bytes)', $response->status());
                return null;
            }
            $mime = $this->detectMime($bytes, (string) $response->header('Content-Type'));
            if (!str_starts_with($mime, 'image/')) {
                $log->fail("Conteúdo não é imagem ({$mime})");
                return null;
            }
            if ($mime !== 'image/jpeg' && function_exists('imagecreatefromstring')) {
                $jpeg = $this->toJpeg($bytes);
                if ($jpeg !== null) {
                    $bytes = $jpeg;
                    $mime = 'image/jpeg';
                }
            }
            $log->ok($response->status(), "{$mime}, " . strlen($bytes) . ' bytes');
            return ['data' => base64_encode($bytes), 'mimetype' => $mime];
        });
    }

    protected function detectMime(string $bytes, string $header): string
    {
        if (function_exists('finfo_open')) {
            $f = finfo_open(FILEINFO_MIME_TYPE);
            $mime = finfo_buffer($f, $bytes) ?: '';
            finfo_close($f);
            if ($mime) {
                return $mime;
            }
        }
        return trim(explode(';', $header)[0]) ?: 'application/octet-stream';
    }

    protected function toJpeg(string $bytes): ?string
    {
        $img = @imagecreatefromstring($bytes);
        if (!$img) {
            return null;
        }
        // fundo branco para imagens com transparência
        $w = imagesx($img);
        $h = imagesy($img);
        $canvas = imagecreatetruecolor($w, $h);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopy($canvas, $img, 0, 0, 0, 0, $w, $h);
        ob_start();
        imagejpeg($canvas, null, 85);
        $out = ob_get_clean();
        imagedestroy($img);
        imagedestroy($canvas);
        return $out ?: null;
    }
}
