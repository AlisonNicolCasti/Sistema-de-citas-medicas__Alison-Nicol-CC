<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UserController
{
    public function index()
    {
        return User::orderBy('id')->paginate(25);
    }

    public function show(User $user)
    {
        return $user;
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:190', 'unique:users'],
            'password' => ['required', 'confirmed', Password::min(12)],
            'role' => ['required', Rule::in(['administrador', 'recepcionista'])],
        ]);
        $data['email'] = strtolower($data['email']);
        $created = DB::transaction(function () use ($request, $data) {
            $created = User::create($data);
            Audit::record($request->user(), 'usuario_creado', 'usuario', $created->id, ['role' => $created->role]);
            return $created;
        });
        return response()->json($created, 201);
    }

    public function update(Request $request, User $user)
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'role' => ['sometimes', 'required', Rule::in(['administrador', 'recepcionista'])],
            'active' => ['sometimes', 'required', 'boolean'],
        ]);
        return $this->updateAccount($request, $user, $data);
    }

    public function destroy(Request $request, User $user)
    {
        $this->updateAccount($request, $user, ['active' => false]);
        return response()->noContent();
    }

    private function updateAccount(Request $request, User $target, array $data): User
    {
        return DB::transaction(function () use ($request, $target, $data) {
            DB::table('admin_locks')->where('id', 1)->lockForUpdate()->first();
            $target = User::lockForUpdate()->findOrFail($target->id);
            abort_unless(in_array($target->role, ['administrador', 'recepcionista'], true), 409,
                'Administra esta cuenta mediante su perfil de paciente o profesional.');
            $nextRole = $data['role'] ?? $target->role;
            $nextActive = (bool) ($data['active'] ?? $target->active);
            if ($target->active && $target->role === 'administrador' && (!$nextActive || $nextRole !== 'administrador')) {
                abort_unless(User::where('id', '<>', $target->id)->where('role', 'administrador')->where('active', true)->exists(),
                    409, 'El último administrador activo debe conservar el acceso.');
            }
            $previous = ['role' => $target->role, 'active' => $target->active];
            $target->update($data);
            Audit::record($request->user(), 'usuario_actualizado', 'usuario', $target->id,
                ['anterior' => $previous, 'role' => $target->role, 'active' => $target->active]);
            return $target;
        }, 3);
    }
}
