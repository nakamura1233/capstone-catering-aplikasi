<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\CateringLoginIdentity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CateringSessionController extends Controller
{
    public function create(): View
    {
        return view('catering.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['identifier' => CateringLoginIdentity::input($request)]);
        $credentials = $request->validate([
            'identifier' => ['required', 'string', 'max:254'],
            'password' => ['required', 'string', 'max:255'],
        ], [
            'identifier.required' => 'Masukkan email atau nomor HP.',
            'password.required' => 'Masukkan kata sandi.',
        ]);

        $identity = CateringLoginIdentity::credentials($credentials['identifier']);
        $authenticated = $identity !== [] && Auth::guard('web')->attempt($identity + [
            'password' => $credentials['password'],
            'catering_role' => ['mandor', 'admin', ...array_keys(User::CATERING_STAFF_ROLES)],
            'catering_active' => true,
        ]);

        if (! $authenticated) {
            throw ValidationException::withMessages(['identifier' => 'Tidak bisa masuk. Periksa email atau nomor HP dan kata sandi.']);
        }

        // Jangan gunakan ulang sesi yang dibuat sebelum identitas diverifikasi.
        $request->session()->regenerate();

        return redirect()->route('catering.panel');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
