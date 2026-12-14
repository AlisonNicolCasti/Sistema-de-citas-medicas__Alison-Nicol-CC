<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

Artisan::command('citas:administrador', function (): int {
    $data = Validator::make([
        'name' => $this->ask('Nombre completo'),
        'email' => strtolower(trim((string) $this->ask('Correo electrónico'))),
        'password' => $this->secret('Contraseña (mínimo 12 caracteres)'),
    ], [
        'name' => ['required', 'string', 'max:150'],
        'email' => ['required', 'email', 'max:190'],
        'password' => ['required', Password::min(12)],
    ])->validate();

    $created = DB::transaction(function () use ($data): bool {
        DB::table('admin_locks')->where('id', 1)->lockForUpdate()->first();
        if (User::where('role', 'administrador')->exists()) {
            return false;
        }
        User::create($data + ['role' => 'administrador']);
        return true;
    }, 3);

    if (!$created) {
        $this->error('Ya existe una cuenta administradora. Usa la gestión de usuarios.');
        return 1;
    }
    $this->info('Cuenta administradora creada.');
    return 0;
})->purpose('Crea la primera cuenta administradora del sistema');
