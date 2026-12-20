<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\CateringLoginIdentity;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CateringAccountController extends Controller
{
    public function registration(): View
    {
        return view('catering.registration');
    }

    public function register(Request $request): RedirectResponse
    {
        $data = $request->validate($this->credentialRules(), [
            'email.required_without' => 'Isi email atau nomor HP untuk mendaftar.',
        ]);

        try {
            $this->createAccount($data, 'mandor');
        } catch (UniqueConstraintViolationException) {
            // Tanggapan publik tetap sama agar kontak akun terdaftar tidak bocor.
        }

        return redirect()->route('login')->with('account_notice', 'Jika pendaftaran dapat diproses, akun Mandor menunggu verifikasi Admin. Hubungi Admin sebelum mencoba masuk.');
    }

    public function index(): View
    {
        Gate::authorize('manage-catering-accounts');

        return view('catering.accounts', [
            'staffRoles' => User::CATERING_STAFF_ROLES,
            'pendingMandors' => User::query()->where('catering_role', 'mandor')->where('catering_active', false)
                ->whereNull('catering_enabled_at')
                ->orderBy('id')->simplePaginate(25, ['id', 'name', 'email', 'phone']),
            'registeredAccounts' => User::query()
                ->whereNotNull('catering_role')
                ->where(fn ($q) => $q->where('catering_active', true)->orWhereNotNull('catering_enabled_at')->orWhere('catering_role', '!=', 'mandor'))
                ->orderByRaw("CASE catering_role WHEN 'admin' THEN 1 WHEN 'direktur' THEN 2 WHEN 'dapur' THEN 3 WHEN 'pengantar' THEN 4 ELSE 5 END")
                ->orderBy('name')
                ->orderBy('id')
                ->get(['id', 'name', 'email', 'phone', 'catering_role', 'catering_active']),
        ]);
    }

    public function storeStaff(Request $request): RedirectResponse
    {
        Gate::authorize('manage-catering-accounts');
        $data = $request->validate($this->credentialRules(requireEmail: true) + [
            'catering_role' => ['required', 'string', Rule::in(array_keys(User::CATERING_STAFF_ROLES))],
        ]);
        $redirect = redirect()->route('catering.panel.accounts');

        try {
            $this->createAccount($data, $data['catering_role'], $request->user());
        } catch (UniqueConstraintViolationException) {
            return $redirect->withErrors(['email' => 'Email atau nomor HP sudah digunakan. Akun lama tidak diubah.'])
                ->withInput($request->only('name', 'email', 'phone', 'catering_role'));
        }

        return $redirect->with('account_notice', 'Akun staf dibuat dan aktif.');
    }

    public function activateMandor(Request $request, string $account): RedirectResponse
    {
        Gate::authorize('manage-catering-accounts');
        $mandor = User::query()->where('catering_role', 'mandor')->findOrFail($account);
        $redirect = redirect()->route('catering.panel.accounts');

        // Status awal harus belum aktif supaya klik ulang tidak menimpa jejak aktivasi.
        $updated = User::query()->whereKey($mandor->id)->where('catering_active', false)->update([
            'catering_active' => true,
            'catering_enabled_by' => $request->user()->id,
            'catering_enabled_at' => now(),
        ]);

        return $redirect->with('account_notice', $updated ? 'Akun Mandor diaktifkan.' : 'Akun Mandor sudah aktif.');
    }

    public function toggleStatus(Request $request, string $account): RedirectResponse
    {
        Gate::authorize('manage-catering-accounts');
        $target = User::query()->whereNotNull('catering_role')->findOrFail($account);
        $redirect = redirect()->route('catering.panel.accounts');

        if ((int) $target->id === (int) $request->user()->id) {
            return $redirect->withErrors(['account' => 'Tidak dapat menonaktifkan akun sendiri yang sedang digunakan.']);
        }

        $data = $request->validate(['active' => ['required', 'boolean']]);
        $active = (bool) $data['active'];
        $target->forceFill([
            'catering_active' => $active,
            'catering_enabled_by' => $active ? $request->user()->id : $target->catering_enabled_by,
            'catering_enabled_at' => $active ? ($target->catering_enabled_at ?? now()) : $target->catering_enabled_at,
        ])->save();

        return $redirect->with('account_notice', $active ? "Akun {$target->name} diaktifkan kembali." : "Akun {$target->name} dinonaktifkan.");
    }

    private function credentialRules(bool $requireEmail = false): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => [$requireEmail ? 'required' : 'required_without:phone', 'nullable', 'string', 'email', 'max:254'],
            'phone' => ['bail', 'nullable', 'string', 'max:32', function (string $attribute, string $value, Closure $fail): void {
                if (CateringLoginIdentity::phone($value) === null) {
                    $fail('Masukkan nomor HP Indonesia yang diawali 08 atau +62.');
                }
            }],
            'password' => ['bail', 'required', 'string', 'min:'.User::CATERING_PASSWORD_MIN_LENGTH, 'confirmed', function (string $attribute, string $value, Closure $fail): void {
                if (strlen($value) > 72 || str_contains($value, "\0")) {
                    $fail('Kata sandi harus valid dan tidak boleh melebihi 72 byte.');
                }
            }],
        ];
    }

    private function createAccount(array $data, string $role, ?User $admin = null): void
    {
        $account = new User([
            'name' => $data['name'],
            'email' => isset($data['email']) ? Str::lower($data['email']) : null,
            'password' => $data['password'],
        ]);
        // Peran publik ditetapkan server; peran staf hanya dari daftar yang divalidasi.
        $account->forceFill([
            'phone' => isset($data['phone']) ? CateringLoginIdentity::phone($data['phone']) : null,
            'catering_role' => $role,
            'catering_active' => $admin !== null,
            'catering_enabled_by' => $admin?->id,
            'catering_enabled_at' => $admin === null ? null : now(),
        ])->save();
    }
}
