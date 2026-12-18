<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Permisos;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Equipo del administrador: administradores, editores, vendedores y analistas. */
class UserAdminController extends Controller
{
    private const ROLES_EQUIPO = ['admin', 'editor', 'vendedor', 'analista'];

    public function index(Request $request)
    {
        $equipo = User::where(fn ($q) => $q->whereIn('role', self::ROLES_EQUIPO)->orWhere('is_admin', true))
            ->orderByRaw("CASE WHEN is_admin = 1 OR role = 'admin' THEN 0 WHEN role = 'editor' THEN 1 WHEN role = 'vendedor' THEN 2 ELSE 3 END")
            ->orderBy('name')->get();

        return view('admin.users.index', [
            'equipo'  => $equipo,
            'conteo'  => $equipo->countBy(fn (User $u) => $u->rolEquipo()),
        ]);
    }

    public function create()
    {
        return view('admin.users.form', ['usuario' => new User(['role' => 'editor'])]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name'     => ['required', 'string', 'max:120'],
            'email'    => ['required', 'email', 'max:190'],
            'role'     => ['required', Rule::in(self::ROLES_EQUIPO)],
            'password' => ['nullable', 'string', 'min:8', 'max:100'],
        ], $this->mensajes());

        $email = Str::lower(trim($data['email']));
        $usuario = User::whereRaw('LOWER(email) = ?', [$email])->first();

        if ($usuario) {
            // La cuenta ya existe (un cliente): se le da el rol del equipo.
            if ($usuario->isStaff()) {
                throw ValidationException::withMessages(['email' => "{$usuario->email} ya es parte del equipo. Edítalo desde la lista."]);
            }
            if ($usuario->role === 'dj' && $usuario->dj_id) {
                throw ValidationException::withMessages(['email' => 'Ese correo es la cuenta de un DJ (su panel dejaría de funcionar). Usa otro correo para el equipo.']);
            }
            $usuario->name = $data['name'];
            $nueva = $data['password'] ?? null;
            $mensaje = "{$usuario->email} ya tenía cuenta en el sitio: ahora es " . Permisos::ROLES[$data['role']] . '.';
        } else {
            $usuario = new User(['name' => $data['name'], 'email' => $email]);
            $nueva = $data['password'] ?: Str::password(12, symbols: false);
            $mensaje = Permisos::ROLES[$data['role']] . " {$email} creado.";
        }

        if ($nueva) {
            $usuario->password = Hash::make($nueva);
        }
        $this->asignarRol($usuario, $data['role']);
        $usuario->save();

        $flash = redirect()->route('admin.users')->with('status', $mensaje);
        // La contraseña generada se muestra una sola vez para entregarla.
        if ($nueva && empty($data['password'])) {
            $flash->with('clave', ['email' => $usuario->email, 'password' => $nueva]);
        }

        return $flash;
    }

    public function edit(User $user)
    {
        abort_unless($user->isStaff(), 404);

        return view('admin.users.form', ['usuario' => $user]);
    }

    public function update(Request $request, User $user)
    {
        abort_unless($user->isStaff(), 404);

        $data = $request->validate([
            'name'     => ['required', 'string', 'max:120'],
            'email'    => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user->id)],
            'role'     => ['required', Rule::in(self::ROLES_EQUIPO)],
            'password' => ['nullable', 'string', 'min:8', 'max:100'],
        ], $this->mensajes());

        if ($data['role'] !== 'admin' && $user->rolEquipo() === 'admin') {
            $this->protegerAdmin($request, $user, 'cambiar el rol de');
        }

        $user->name = $data['name'];
        $user->email = Str::lower(trim($data['email']));
        if (! empty($data['password'])) {
            $user->password = Hash::make($data['password']);
        }
        $this->asignarRol($user, $data['role']);
        $user->save();

        return redirect()->route('admin.users')->with('status', "{$user->name} actualizado: " . Permisos::ROLES[$data['role']] . '.');
    }

    /** Quita el acceso al administrador (la cuenta queda como cliente, con sus compras). */
    public function destroy(Request $request, User $user)
    {
        abort_unless($user->isStaff(), 404);
        if ($user->rolEquipo() === 'admin') {
            $this->protegerAdmin($request, $user, 'quitar el acceso a');
        } elseif ($user->id === $request->user()->id) {
            return back()->withErrors(['equipo' => 'No puedes quitarte el acceso a ti mismo.']);
        }

        $user->forceFill(['role' => 'customer', 'is_admin' => false])->save();

        return redirect()->route('admin.users')->with('status', "{$user->name} ya no tiene acceso al administrador (su cuenta de cliente sigue activa).");
    }

    private function asignarRol(User $user, string $rol): void
    {
        $user->role = $rol;
        $user->is_admin = $rol === 'admin';
    }

    /** Nunca dejar el sitio sin administradores ni quitarse el rol a uno mismo. */
    private function protegerAdmin(Request $request, User $user, string $accion): void
    {
        if ($user->id === $request->user()->id) {
            throw ValidationException::withMessages(['role' => "No puedes {$accion} tu propia cuenta de administrador. Pídeselo a otro administrador."]);
        }
        $admins = User::where(fn ($q) => $q->where('role', 'admin')->orWhere('is_admin', true))->count();
        if ($admins <= 1) {
            throw ValidationException::withMessages(['role' => 'Debe quedar al menos un administrador.']);
        }
    }

    private function mensajes(): array
    {
        return [
            'email.unique'  => 'Ya existe otra cuenta con ese correo.',
            'password.min'  => 'La contraseña debe tener al menos 8 caracteres.',
        ];
    }
}
