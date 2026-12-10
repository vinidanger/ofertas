<?php

namespace App\Http\Controllers;

use App\Billing\SubscriptionService;
use App\Models\Account;
use App\Models\Coupon;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    public function showLogin()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);
        if (!Auth::attempt($data, $request->boolean('remember'))) {
            return back()->withInput($request->only('email'))->with('error', 'E-mail ou senha incorretos.');
        }
        $request->session()->regenerate();
        $user = $request->user();
        $user->update(['last_login_at' => now()]);

        if ($user->is_super_admin && !$user->accounts()->exists()) {
            return redirect()->intended(route('admin.dashboard'));
        }
        return redirect()->intended(route('app.dashboard'));
    }

    public function showRegister(Request $request)
    {
        $plans = Plan::where('is_public', true)->where('is_active', true)->orderBy('sort')->orderBy('price_monthly')->get();
        return view('auth.register', ['plans' => $plans, 'selected' => $request->query('plano')]);
    }

    public function register(Request $request, SubscriptionService $subscriptions)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'phone' => ['required', 'string', 'min:10', 'max:20'],
            'password' => ['required', 'confirmed', Password::min(8)],
            'plan' => ['required', 'exists:plans,slug'],
            'coupon' => ['nullable', 'string', 'max:40'],
            'terms' => ['accepted'],
        ], [
            'terms.accepted' => 'Você precisa aceitar os termos de uso.',
            'email.unique' => 'Já existe uma conta com este e-mail.',
        ]);

        $plan = Plan::where('slug', $data['plan'])->where('is_public', true)->where('is_active', true)->firstOrFail();
        $coupon = null;
        if (!empty($data['coupon'])) {
            $coupon = Coupon::where('code', strtoupper(trim($data['coupon'])))->first();
            if (!$coupon || !$coupon->isValid()) {
                return back()->withInput()->with('error', 'Cupom inválido ou expirado.');
            }
        }

        $user = DB::transaction(function () use ($data, $plan, $coupon, $subscriptions) {
            $user = User::create([
                'name' => $data['name'],
                'email' => strtolower($data['email']),
                'phone' => preg_replace('/\D/', '', $data['phone']),
                'password' => $data['password'],
            ]);
            $account = Account::create(['name' => $data['name'], 'owner_user_id' => $user->id, 'status' => Account::STATUS_ACTIVE]);
            $account->users()->attach($user->id, ['role' => 'owner']);
            $user->update(['current_account_id' => $account->id]);
            $subscriptions->startTrial($account, $plan, $coupon);
            $coupon?->increment('used');
            return $user;
        });

        Auth::login($user);
        $request->session()->regenerate();
        return redirect()->route('app.dashboard')->with('success', 'Conta criada! Siga os passos abaixo para começar.');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('login');
    }
}
