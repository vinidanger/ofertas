<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;

/** "Esqueci minha senha": link por e-mail (SMTP configurado em ADM → Configurações). */
class PasswordResetController extends Controller
{
    public function showForgot()
    {
        return view('auth.forgot');
    }

    public function sendLink(Request $request)
    {
        $request->validate(['email' => ['required', 'email']]);
        try {
            Password::sendResetLink(['email' => strtolower($request->input('email'))]);
        } catch (\Throwable $e) {
            report($e);
            return back()->withInput()->with('error', 'Não foi possível enviar o e-mail agora. Tente mais tarde ou fale com o suporte.');
        }
        // mesma resposta exista ou não a conta (não revela quais e-mails estão cadastrados)
        return back()->with('success', 'Se o e-mail estiver cadastrado, você vai receber um link para criar uma nova senha. Confira também o spam.');
    }

    public function showReset(Request $request, string $token)
    {
        return view('auth.reset', ['token' => $token, 'email' => $request->query('email')]);
    }

    public function reset(Request $request)
    {
        $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
        ]);

        $status = Password::reset(
            ['email' => strtolower($request->input('email'))] + $request->only('password', 'password_confirmation', 'token'),
            function (User $user, string $password) {
                $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
                event(new PasswordReset($user));
            }
        );

        return $status === Password::PASSWORD_RESET
            ? redirect()->route('login')->with('success', 'Senha alterada. Entre com a nova senha.')
            : back()->withInput($request->only('email'))->with('error', 'Link inválido ou expirado. Peça um novo.');
    }
}
