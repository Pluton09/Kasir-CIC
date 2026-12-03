<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdatePasswordRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class PasswordController extends Controller
{
    public function edit(): View
    {
        return view('auth.password');
    }

    public function update(UpdatePasswordRequest $request): RedirectResponse
    {
        $request->user()->update([
            'password' => Hash::make($request->string('password')->toString()),
        ]);

        // Ganti ID sesi agar sesi lama tidak bisa dipakai lagi.
        $request->session()->regenerate();

        return back()->with('success', 'Kata sandi berhasil diganti. Gunakan kata sandi baru saat login berikutnya.');
    }
}
