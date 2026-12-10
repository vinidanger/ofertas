<?php

namespace App\Http\Controllers;

use App\Models\Plan;

class PublicController extends Controller
{
    public function home()
    {
        return view('public.home', ['plans' => $this->plans()]);
    }

    public function pricing()
    {
        return view('public.pricing', ['plans' => $this->plans()]);
    }

    /** Rota do painel certo para quem está logado (ADM sem conta própria vai ao ADM). */
    public static function panelRoute(): string
    {
        $user = auth()->user();
        return $user && $user->is_super_admin && !$user->accounts()->exists() ? 'admin.dashboard' : 'app.dashboard';
    }

    protected function plans()
    {
        return Plan::where('is_public', true)->where('is_active', true)->orderBy('sort')->orderBy('price_monthly')->get();
    }
}
