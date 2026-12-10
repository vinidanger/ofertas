<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\PlatformSetting;
use App\Support\Brand;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** ADM → Marca e landing: nome, logos, cor, tema e textos da página inicial. */
class BrandController extends Controller
{
    /** Pasta pública (sem depender do storage:link, que costuma faltar em hospedagem). */
    public const DIR = 'uploads/brand';

    public const IMAGES = ['logo', 'logo_dark', 'favicon'];

    public function edit()
    {
        return view('admin.brand');
    }

    public function update(Request $request)
    {
        $image = ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048']; // sem SVG: pode carregar script
        $rules = [
            'name' => ['nullable', 'string', 'max:60'],
            'accent' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'theme' => ['required', Rule::in(array_keys(Brand::THEMES))],
            'logo' => $image,
            'logo_dark' => $image,
            'favicon' => $image,
        ];
        foreach (Brand::TEXTS as $key => $_) {
            $rules[$key] = ['nullable', 'string', 'max:400'];
        }
        foreach (Brand::LEGAL as $key => $_) {
            $rules[$key] = ['nullable', 'string', 'max:255'];
        }
        $rules['legal_email'][] = 'email';
        $data = $request->validate($rules, [
            'accent.regex' => 'Cor inválida. Use o formato #RRGGBB.',
            '*.mimes' => 'Envie a imagem em PNG, JPG ou WEBP.',
            '*.max' => 'Imagem muito grande (máx. 2 MB).',
        ]);

        PlatformSetting::setValue('brand_name', trim((string) ($data['name'] ?? '')) ?: null);
        PlatformSetting::setValue('brand_accent', !empty($data['accent']) ? strtolower($data['accent']) : null);
        PlatformSetting::setValue('brand_theme', $data['theme']);
        PlatformSetting::setValue('brand_show_name', $request->boolean('show_name') ? '1' : '0');

        foreach (Brand::TEXTS as $key => [$label, $default]) {
            $value = trim((string) ($data[$key] ?? ''));
            // igual ao padrão = não grava (assim melhorias futuras no texto padrão continuam valendo)
            PlatformSetting::setValue('brand_' . $key, $value === '' || $value === $default ? null : $value);
        }

        foreach (Brand::LEGAL as $key => $_) {
            PlatformSetting::setValue('brand_' . $key, trim((string) ($data[$key] ?? '')) ?: null);
        }

        foreach (self::IMAGES as $field) {
            if ($request->boolean('remove_' . $field)) {
                $this->deleteFile(Brand::get($field));
                PlatformSetting::setValue('brand_' . $field, null);
            }
            if ($request->file($field) instanceof UploadedFile) {
                $this->deleteFile(Brand::get($field));
                PlatformSetting::setValue('brand_' . $field, $this->store($request->file($field), $field));
            }
        }

        AdminAuditLog::record('brand.update');
        return back()->with('success', 'Marca e landing atualizadas.');
    }

    protected function store(UploadedFile $file, string $field): string
    {
        $dir = public_path(self::DIR);
        File::ensureDirectoryExists($dir);
        $ext = strtolower($file->getClientOriginalExtension()) === 'jpeg' ? 'jpg' : strtolower($file->guessExtension() ?: 'png');
        $name = $field . '-' . Str::random(8) . '.' . $ext; // nome novo a cada envio: sem cache velho no navegador
        $file->move($dir, $name);
        return self::DIR . '/' . $name;
    }

    protected function deleteFile(?string $path): void
    {
        // só apaga dentro da pasta da marca
        if ($path && str_starts_with($path, self::DIR . '/') && !str_contains($path, '..')) {
            File::delete(public_path($path));
        }
    }
}
