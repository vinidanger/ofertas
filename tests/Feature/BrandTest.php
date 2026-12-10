<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\BrandController;
use App\Models\User;
use App\Support\Brand;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class BrandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    protected function tearDown(): void
    {
        foreach (glob(public_path(BrandController::DIR . '/*-*')) ?: [] as $f) {
            // só os arquivos criados pelo teste (nome com sufixo aleatório)
            if (filemtime($f) >= ($this->started ?? 0)) {
                File::delete($f);
            }
        }
        parent::tearDown();
    }

    protected int $started = 0;

    protected function admin(): User
    {
        $this->started = time() - 1;
        return User::where('is_super_admin', true)->first();
    }

    public function test_landing_uses_defaults_without_brand(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('data-theme-default="auto"', false)
            ->assertSee('<span class="hl">piloto automático</span>', false)
            ->assertSee('--accent:#e8590c', false);
    }

    public function test_admin_saves_brand_and_landing_reflects_it(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.brand.edit'))->assertOk()->assertSee('Marca e landing');

        $this->actingAs($admin)->put(route('admin.brand.update'), [
            'name' => 'Pague Menos, Pô!',
            'accent' => '#FFD60A',
            'theme' => 'dark',
            'show_name' => '1',
            'hero_title' => 'Ofertas <b>reais</b> todo dia.',
            'hero_highlight' => 'todo dia',
            'cta_label' => Brand::TEXTS['cta_label'][1], // igual ao padrão: não grava
            'logo' => UploadedFile::fake()->image('logo.png', 200, 200),
        ])->assertSessionHas('success');

        $this->assertNull(\App\Models\PlatformSetting::where('key', 'brand_cta_label')->value('value'));
        $logo = Brand::get('logo');
        $this->assertStringStartsWith('uploads/brand/logo-', $logo);
        $this->assertFileExists(public_path($logo));

        auth()->logout();
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('data-theme-default="dark"', $html);
        $this->assertStringContainsString('--accent:#ffd60a', $html);
        $this->assertStringContainsString('--on-accent:#111111', $html); // amarelo pede texto escuro
        $this->assertStringContainsString(asset($logo), $html);
        $this->assertStringContainsString('Pague Menos, Pô!', $html);
        // título escapado + destaque
        $this->assertStringContainsString('Ofertas &lt;b&gt;reais&lt;/b&gt; <span class="hl">todo dia</span>.', $html);
    }

    public function test_svg_and_bad_color_are_rejected(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->put(route('admin.brand.update'), [
            'theme' => 'light',
            'accent' => 'red',
            'logo' => UploadedFile::fake()->create('logo.svg', 5, 'image/svg+xml'),
        ])->assertSessionHasErrors(['accent', 'logo']);
        $this->assertNull(Brand::get('logo'));
    }

    public function test_remove_logo_deletes_file(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->put(route('admin.brand.update'), ['theme' => 'auto', 'logo' => UploadedFile::fake()->image('l.png')]);
        $path = Brand::get('logo');
        $this->actingAs($admin)->put(route('admin.brand.update'), ['theme' => 'auto', 'remove_logo' => '1']);
        $this->assertNull(Brand::get('logo'));
        $this->assertFileDoesNotExist(public_path($path));
    }

    public function test_non_admin_cannot_change_brand(): void
    {
        $client = User::create(['name' => 'Cliente', 'email' => 'cli@teste.com', 'password' => 'segredo123']);
        $this->actingAs($client)->put(route('admin.brand.update'), ['theme' => 'dark'])->assertForbidden();
    }
}
