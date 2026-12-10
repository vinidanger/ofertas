<?php

namespace App\Http\Controllers\App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use App\Services\Logging\Activity;

class ProfileController extends AppController
{
    public function edit()
    {
        return view('app.profile', ['user' => auth()->user(), 'account' => $this->account()]);
    }

    public function update(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', Rule::unique('users')->ignore($user->id)],
            'phone' => ['required', 'string', 'min:10', 'max:20'],
            'account_name' => ['required', 'string', 'max:120'],
            'document' => ['nullable', 'string', 'max:20'],
            'current_password' => ['nullable', 'required_with:password'],
            'password' => ['nullable', 'confirmed', Password::min(8)],
        ]);
        if (!empty($data['password']) && !Hash::check($data['current_password'], $user->password)) {
            return back()->with('error', 'Senha atual incorreta.');
        }
        $user->update(array_filter([
            'name' => $data['name'],
            'email' => strtolower($data['email']),
            'phone' => preg_replace('/\D/', '', $data['phone']),
            'password' => $data['password'] ?? null,
        ]));
        if ($this->isOwner()) {
            $this->account()->update(['name' => $data['account_name'], 'document' => $data['document'] ?? null]);
        }
        Activity::log('Atualizou os dados cadastrais' . (!empty($data['password']) ? ' e a senha' : '') . '.');
        return back()->with('success', 'Dados atualizados.');
    }
}
