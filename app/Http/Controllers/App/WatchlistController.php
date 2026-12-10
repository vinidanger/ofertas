<?php

namespace App\Http\Controllers\App;

use App\Models\WatchlistItem;
use App\Services\OfferFactory;
use Illuminate\Http\Request;
use App\Services\Logging\Activity;

class WatchlistController extends AppController
{
    public function index()
    {
        return view('app.watchlist', [
            'items' => WatchlistItem::with('product.store')->latest()->paginate(30),
            'limit' => $this->limits()->limit($this->account(), 'watchlist'),
        ]);
    }

    public function store(Request $request, OfferFactory $factory)
    {
        $this->limits()->assertCanAdd($this->account(), 'watchlist');
        $data = $request->validate([
            'url' => ['required', 'url', 'max:2000'],
            'target_price' => ['nullable', 'numeric', 'min:0.01'],
        ]);
        $product = $factory->productFromUrl($data['url']);
        WatchlistItem::updateOrCreate(['product_id' => $product->id], [
            'target_price' => $data['target_price'] ?? null,
            'active' => true,
        ]);
        Activity::log('Adicionou à watchlist: ' . mb_substr($product->title, 0, 80));
        return back()->with('success', 'Produto adicionado: ' . mb_substr($product->title, 0, 60) . ' (hoje R$ ' . number_format((float) $product->current_price, 2, ',', '.') . ')');
    }

    public function update(Request $request, WatchlistItem $item)
    {
        $data = $request->validate(['target_price' => ['nullable', 'numeric', 'min:0.01']]);
        $item->update(['target_price' => $data['target_price'] ?? null, 'active' => $request->boolean('active'), 'last_notified_price' => null]);
        return back()->with('success', 'Atualizado.');
    }

    public function destroy(WatchlistItem $item)
    {
        $item->delete();
        return back()->with('success', 'Removido da watchlist.');
    }
}
