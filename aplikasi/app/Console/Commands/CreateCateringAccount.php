<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class CreateCateringAccount extends Command
{
    protected $signature = 'catering:account';

    protected $description = 'Buat akun Mandor atau Admin baru secara interaktif untuk lingkungan lokal';

    public function handle(): int
    {
        if (! app()->environment('local', 'testing') || ! $this->input->isInteractive()) {
            $this->error('Jalankan perintah ini secara interaktif di lingkungan lokal.');

            return self::FAILURE;
        }

        $name = trim((string) $this->ask('Nama akun'));
        $email = Str::lower(trim((string) $this->ask('Email')));
        $identity = Validator::make(compact('name', 'email'), [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:254'],
        ]);

        if ($identity->fails()) {
            $this->error('Nama atau email tidak valid.');

            return self::FAILURE;
        }

        if (User::query()->where('email', $email)->exists()) {
            $this->error('Email sudah digunakan. Akun lama tidak diubah.');

            return self::FAILURE;
        }

        $role = $this->choice('Peran', ['mandor', 'admin']);
        // Masukan disembunyikan di terminal dan tidak diterima sebagai argumen CLI.
        $password = (string) $this->secret('Kata sandi', false);
        $confirmation = (string) $this->secret('Ulangi kata sandi', false);

        if (Str::length($password) < User::CATERING_PASSWORD_MIN_LENGTH || strlen($password) > 72 || str_contains($password, "\0") || $password !== $confirmation) {
            $this->error('Gunakan kata sandi minimal '.User::CATERING_PASSWORD_MIN_LENGTH.' karakter, maksimum 72 byte, dan ulangi dengan tepat.');

            return self::FAILURE;
        }

        // User memakai cast `hashed`. Peran hanya diatur oleh perintah lokal ini,
        // bukan oleh payload pengguna dari HTTP.
        $account = new User(['name' => $name, 'email' => $email, 'password' => $password]);
        $account->catering_role = $role;

        try {
            $account->save();
        } catch (UniqueConstraintViolationException) {
            $this->error('Email sudah digunakan. Akun lama tidak diubah.');

            return self::FAILURE;
        }

        $this->info('Akun katering dibuat.');

        return self::SUCCESS;
    }
}
