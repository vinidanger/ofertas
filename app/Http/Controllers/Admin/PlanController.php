<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class PlanController extends Controller
{
    public function index()
    {
        $counts = Subscription::selectRaw('plan_id, COUNT(*) c')->whereIn('status', ['trial', 'active', 'past_due'])->groupBy('plan_id')->pluck('c', 'plan_id');
        return view('admin.plans.index', ['plans' => Plan::orderBy('sort')->get(), 'counts' => $counts]);
    }

    public function create()
    {
        return view('admin.plans.form', ['plan' => new Plan(['is_active' => true, 'is_public' => true, 'trial_days' => 7])]);
    }

    public function store(Request $request)
    {
        $plan = Plan::create($this->validated($request));
        AdminAuditLog::record('plan.create', null, ['plan' => $plan->id]);
        return redirect()->route('admin.plans.index')->with('success', 'Plano criado.');
    }

    public function edit(Plan $plan)
    {
        return view('admin.plans.form', compact('plan'));
    }

    public function update(Request $request, Plan $plan)
    {
        $plan->update($this->validated($request, $plan));
        AdminAuditLog::record('plan.update', null, ['plan' => $plan->id]);
        return redirect()->route('admin.plans.index')->with('success', 'Plano atualizado. Limites valem na hora para todos os assinantes.');
    }

    public function destroy(Plan $plan)
    {
        if (Subscription::where('plan_id', $plan->id)->exists()) {
            $plan->update(['is_active' => false, 'is_public' => false]);
            return back()->with('success', 'O plano tem assinaturas, então foi apenas desativado.');
        }
        $plan->delete();
        return back()->with('success', 'Plano removido.');
    }

    protected function validated(Request $request, ?Plan $plan = null): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:80'],
            'slug' => ['nullable', 'string', 'max:80', Rule::unique('plans', 'slug')->ignore($plan?->id)],
            'description' => ['nullable', 'string', 'max:1000'],
            'price_monthly' => ['required', 'numeric', 'min:0'],
            'trial_days' => ['required', 'integer', 'min:0', 'max:90'],
            'sort' => ['nullable', 'integer'],
        ];
        foreach (array_keys(Plan::LIMITS) as $key) {
            $rules["limits.{$key}"] = ['nullable', 'integer', 'min:0'];
        }
        $data = $request->validate($rules);

        $limits = [];
        foreach (array_keys(Plan::LIMITS) as $key) {
            $v = $data['limits'][$key] ?? null;
            $limits[$key] = ($v === null || $v === '') ? null : (int) $v;
        }
        foreach (array_keys(Plan::FEATURES) as $key) {
            $limits['features'][$key] = $request->boolean("features.{$key}");
        }

        return [
            'name' => $data['name'],
            'slug' => $data['slug'] ?: Str::slug($data['name']),
            'description' => $data['description'] ?? null,
            'price_monthly' => $data['price_monthly'],
            'trial_days' => $data['trial_days'],
            'sort' => $data['sort'] ?? 0,
            'limits' => $limits,
            'is_public' => $request->boolean('is_public'),
            'is_active' => $request->boolean('is_active'),
        ];
    }
}
