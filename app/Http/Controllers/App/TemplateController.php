<?php

namespace App\Http\Controllers\App;

use App\Models\MessageTemplate;
use App\Models\Product;
use App\Models\Store;
use App\Services\MessageFormatter;
use Illuminate\Http\Request;
use App\Services\Logging\Activity;

class TemplateController extends AppController
{
    public function index()
    {
        $templates = MessageTemplate::orderBy('account_id')->orderBy('id')->get();
        $formatter = app(MessageFormatter::class);
        [$product, $price, $reference, $discount] = $this->sampleProduct();
        $previews = $templates->mapWithKeys(fn ($t) => [$t->id => $formatter->render($t->body, $product, $price, $reference, $discount, 'https://meli.la/exemplo')]);

        return view('app.templates.index', [
            'templates' => $templates,
            'previews' => $previews,
            'limit' => $this->limits()->limit($this->account(), 'templates'),
            'rotating' => (bool) (app(\App\Whatsapp\AntibanPolicy::class)->config()['rotate_templates'] ?? false),
        ]);
    }

    /** Produto de exemplo para a prévia (o mais recente com desconto, ou um fictício). */
    protected function sampleProduct(): array
    {
        $product = Product::with('store')->whereNotNull('original_price')->whereColumn('original_price', '>', 'current_price')->latest('last_seen_at')->first();
        if (!$product) {
            $product = new Product(['title' => 'Air Fryer Mondial 4L Family Inox', 'rating' => 4.8, 'sales_count' => 5300, 'current_price' => 229.90, 'original_price' => 399.90]);
            $product->setRelation('store', new Store(['name' => 'Mercado Livre', 'key' => 'ml']));
        }
        $price = (float) $product->current_price;
        $reference = (float) $product->original_price;
        return [$product, $price, $reference, round((1 - $price / $reference) * 100, 1)];
    }

    public function create()
    {
        $this->limits()->assertCanAdd($this->account(), 'templates');
        return view('app.templates.form', ['template' => new MessageTemplate(['body' => MessageTemplate::DEFAULT_BODY, 'active' => true])]);
    }

    public function store(Request $request)
    {
        $this->limits()->assertCanAdd($this->account(), 'templates');
        $t = MessageTemplate::create($this->validated($request));
        Activity::log("Criou o modelo de mensagem \"{$t->name}\".");
        return redirect()->route('app.templates.index')->with('success', 'Template criado.');
    }

    public function edit(MessageTemplate $template)
    {
        abort_if($template->isGlobal(), 403, 'O template padrão não pode ser editado — crie um seu.');
        return view('app.templates.form', compact('template'));
    }

    public function update(Request $request, MessageTemplate $template)
    {
        abort_if($template->isGlobal(), 403);
        $template->update($this->validated($request));
        Activity::log("Editou o modelo de mensagem \"{$template->name}\".");
        return redirect()->route('app.templates.index')->with('success', 'Template atualizado.');
    }

    public function destroy(MessageTemplate $template)
    {
        abort_if($template->isGlobal(), 403);
        $template->delete();
        return redirect()->route('app.templates.index')->with('success', 'Template removido.');
    }

    public function preview(Request $request, MessageFormatter $formatter)
    {
        $body = (string) $request->input('body', '');
        $product = Product::with('store')->whereNotNull('image_url')->latest('last_seen_at')->first()
            ?? tap(new Product([
                'title' => 'Air Fryer Mondial 4L Family Inox',
                'rating' => 4.8,
                'sales_count' => 5300,
                'current_price' => 229.90,
            ]), fn ($p) => $p->setRelation('store', new Store(['name' => 'Shopee'])));

        $price = (float) $product->current_price;
        $reference = $product->original_price ? (float) $product->original_price : round($price * 1.6, 2);
        $discount = round((1 - $price / $reference) * 100);
        return response()->json(['text' => $formatter->render($body, $product, $price, $reference, $discount, 'https://s.shopee.com.br/exemplo')]);
    }

    protected function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'body' => ['required', 'string', 'max:3000'],
        ]);
        if (!str_contains($data['body'], '{link}')) {
            abort(back()->withInput()->with('error', 'O template precisa ter {link}, senão a mensagem sai sem o seu link de afiliado.'));
        }
        $data['active'] = $request->boolean('active', true);
        return $data;
    }
}
