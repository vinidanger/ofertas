<?php

namespace App\Services\Reports;

use App\Models\AccountOffer;
use App\Models\Conversion;
use App\Models\Dispatch;
use App\Models\Group;
use App\Models\LinkClick;
use App\Models\TrackedLink;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Relatórios da conta atual (usa o escopo de tenant — rodar com CurrentAccount definido).
 */
class AccountReport
{
    public function __construct(public CarbonImmutable $from, public CarbonImmutable $to)
    {
    }

    public static function forDays(int $days): self
    {
        $to = CarbonImmutable::now()->endOfDay();
        return new self($to->subDays($days - 1)->startOfDay(), $to);
    }

    public static function between(string $from, string $to): self
    {
        return new self(CarbonImmutable::parse($from)->startOfDay(), CarbonImmutable::parse($to)->endOfDay());
    }

    protected function dispatches()
    {
        return Dispatch::whereBetween('sent_at', [$this->from, $this->to]);
    }

    protected function clicks()
    {
        return LinkClick::where('is_bot', false)->whereBetween('clicked_at', [$this->from, $this->to]);
    }

    protected function conversions()
    {
        return Conversion::whereBetween('purchased_at', [$this->from, $this->to])->where(fn ($q) => $q->whereNull('order_status')->orWhereNotIn('order_status', ['CANCELLED', 'CANCELED', 'INVALID']));
    }

    public function summary(): array
    {
        $sent = (clone $this->dispatches())->where('status', 'sent')->count();
        $failed = (clone $this->dispatches())->where('status', 'failed')->count();
        $clicks = (clone $this->clicks())->count();
        $uniqueClicks = DB::query()->fromSub((clone $this->clicks())->select('tracked_link_id', 'ip_hash')->distinct(), 'u')->count();
        $sales = (clone $this->conversions())->count();
        $commission = (float) (clone $this->conversions())->sum('commission');
        $revenue = (float) (clone $this->conversions())->sum('amount');
        $avgDiscount = (float) AccountOffer::where('status', 'sent')->whereBetween('updated_at', [$this->from, $this->to])->avg('discount_pct');
        $trackedSends = TrackedLink::whereBetween('created_at', [$this->from, $this->to])->count();

        return [
            'sent' => $sent,
            'failed' => $failed,
            'success_rate' => ($sent + $failed) ? round($sent / ($sent + $failed) * 100, 1) : null,
            'clicks' => $clicks,
            'unique_clicks' => $uniqueClicks,
            'clicks_per_send' => $trackedSends ? round($clicks / $trackedSends, 1) : null,
            'sales' => $sales,
            'revenue' => $revenue,
            'commission' => $commission,
            'avg_discount' => round($avgDiscount, 1),
            'pending' => AccountOffer::where('status', 'pending')->count(),
            'expired' => AccountOffer::where('status', 'expired')->whereBetween('updated_at', [$this->from, $this->to])->count(),
        ];
    }

    /** Série diária: envios, falhas, cliques, vendas, comissão. */
    public function daily(): array
    {
        $days = [];
        for ($d = $this->from; $d->lte($this->to); $d = $d->addDay()) {
            $days[$d->toDateString()] = ['sent' => 0, 'failed' => 0, 'clicks' => 0, 'sales' => 0, 'commission' => 0.0];
        }
        foreach ((clone $this->dispatches())->selectRaw('DATE(sent_at) d, status, COUNT(*) c')->groupBy('d', 'status')->get() as $r) {
            if (isset($days[$r->d])) {
                $days[$r->d][$r->status === 'sent' ? 'sent' : 'failed'] += (int) $r->c;
            }
        }
        foreach ((clone $this->clicks())->selectRaw('DATE(clicked_at) d, COUNT(*) c')->groupBy('d')->get() as $r) {
            if (isset($days[$r->d])) {
                $days[$r->d]['clicks'] = (int) $r->c;
            }
        }
        foreach ((clone $this->conversions())->selectRaw('DATE(purchased_at) d, COUNT(*) c, SUM(commission) s')->groupBy('d')->get() as $r) {
            if (isset($days[$r->d])) {
                $days[$r->d]['sales'] = (int) $r->c;
                $days[$r->d]['commission'] = (float) $r->s;
            }
        }
        return $days;
    }

    /** Envios e cliques por hora do dia (0–23) — mostra o melhor horário. */
    public function byHour(): array
    {
        $hours = array_fill(0, 24, ['sent' => 0, 'clicks' => 0]);
        $hourExpr = DB::connection()->getDriverName() === 'sqlite' ? "CAST(strftime('%H', :col) AS INTEGER)" : 'HOUR(:col)';
        foreach ((clone $this->dispatches())->where('status', 'sent')->selectRaw(str_replace(':col', 'sent_at', $hourExpr) . ' h, COUNT(*) c')->groupBy('h')->get() as $r) {
            $hours[(int) $r->h]['sent'] = (int) $r->c;
        }
        foreach ((clone $this->clicks())->selectRaw(str_replace(':col', 'clicked_at', $hourExpr) . ' h, COUNT(*) c')->groupBy('h')->get() as $r) {
            $hours[(int) $r->h]['clicks'] = (int) $r->c;
        }
        return $hours;
    }

    public function byGroup(): array
    {
        $rows = [];
        foreach (Group::orderBy('name')->get() as $g) {
            $rows[$g->id] = ['group' => $g, 'sent' => 0, 'failed' => 0, 'clicks' => 0, 'sales' => 0, 'commission' => 0.0];
        }
        foreach ((clone $this->dispatches())->selectRaw('group_id, status, COUNT(*) c')->groupBy('group_id', 'status')->get() as $r) {
            if (isset($rows[$r->group_id])) {
                $rows[$r->group_id][$r->status === 'sent' ? 'sent' : 'failed'] += (int) $r->c;
            }
        }
        foreach ((clone $this->clicks())->selectRaw('group_id, COUNT(*) c')->groupBy('group_id')->get() as $r) {
            if (isset($rows[$r->group_id])) {
                $rows[$r->group_id]['clicks'] = (int) $r->c;
            }
        }
        foreach ((clone $this->conversions())->selectRaw('group_id, COUNT(*) c, SUM(commission) s')->groupBy('group_id')->get() as $r) {
            if (isset($rows[$r->group_id])) {
                $rows[$r->group_id]['sales'] = (int) $r->c;
                $rows[$r->group_id]['commission'] = (float) $r->s;
            }
        }
        return array_values($rows);
    }

    public function byStore(): array
    {
        return (clone $this->dispatches())->where('dispatches.status', 'sent')
            ->join('products', 'products.id', '=', 'dispatches.product_id')
            ->join('stores', 'stores.id', '=', 'products.store_id')
            ->selectRaw('stores.name, COUNT(*) c')->groupBy('stores.name')->pluck('c', 'stores.name')->all();
    }

    /** Produtos com mais cliques (ou mais envios se não houver rastreio). */
    public function topProducts(int $limit = 10)
    {
        $byClicks = TrackedLink::with('product.store')
            ->whereBetween('created_at', [$this->from, $this->to])
            ->selectRaw('product_id, SUM(clicks) clicks, COUNT(*) sends')->groupBy('product_id')
            ->orderByDesc('clicks')->limit($limit)->get();
        if ($byClicks->sum('clicks') > 0) {
            return $byClicks;
        }
        return (clone $this->dispatches())->where('status', 'sent')->with('product.store')
            ->selectRaw('product_id, COUNT(*) sends, 0 clicks')->groupBy('product_id')
            ->orderByDesc('sends')->limit($limit)->get();
    }

    public function failureReasons(int $limit = 8)
    {
        return (clone $this->dispatches())->where('status', 'failed')->whereNotNull('error')
            ->selectRaw('error, COUNT(*) c')->groupBy('error')->orderByDesc('c')->limit($limit)->get();
    }

    public function latestConversions(int $limit = 20)
    {
        return (clone $this->conversions())->with('group', 'store')->latest('purchased_at')->limit($limit)->get();
    }
}
