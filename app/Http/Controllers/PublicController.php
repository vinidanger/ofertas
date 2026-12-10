<?php

namespace App\Http\Controllers;

use App\Models\Plan;

class PublicController extends Controller
{
    public function home()
    {
        if (auth()->check()) {
            return redirect()->route(auth()->user()->is_super_admin && !auth()->user()->accounts()->exists() ? 'admin.dashboard' : 'app.dashboard');
        }
        return view('public.home', ['plans' => $this->plans()]);
    }

    public function pricing()
    {
        return view('public.pricing', ['plans' => $this->plans()]);
    }

    protected function plans()
    {
        return Plan::where('is_public', true)->where('is_active', true)->orderBy('sort')->orderBy('price_monthly')->get();
    }
}
