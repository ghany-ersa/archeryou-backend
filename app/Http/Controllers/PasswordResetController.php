<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\PasswordResetLink;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PasswordResetController extends Controller
{
    public function edit(Request $request, User $user)
    {
        $this->ensureUsable($request, $user);

        return view('password-reset', ['user' => $user, 'done' => false]);
    }

    public function update(Request $request, User $user)
    {
        $this->ensureUsable($request, $user);

        $data = $request->validate(['password' => ['required', 'string', 'min:8', 'max:72', 'confirmed']], [
            'password.required' => 'Isi kata sandi baru.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
            'password.max' => 'Kata sandi maksimal 72 karakter.',
            'password.confirmed' => 'Ulangi kata sandi dengan sama persis.',
        ]);

        $user->forceFill(['password' => $data['password'], 'remember_token' => Str::random(60)])->save();
        $user->tokens()->delete();

        return view('password-reset', ['user' => $user, 'done' => true]);
    }

    private function ensureUsable(Request $request, User $user): void
    {
        abort_unless(
            hash_equals(PasswordResetLink::fingerprint($user), (string) $request->query('v')),
            403,
            'Link ini sudah dipakai atau tidak berlaku. Minta link baru ke admin.',
        );
    }
}
