<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

/**
 * Crea un administrador o recupera el acceso de uno existente.
 * A diferencia de db:seed, no toca planes ni ningún otro dato.
 */
class CrearAdmin extends Command
{
    protected $signature = 'admin:crear
        {email? : Correo del administrador}
        {--nombre=Administrador : Nombre, solo si la cuenta es nueva}
        {--listar : Solo muestra los administradores actuales}';

    protected $description = 'Crea un administrador o restablece su contraseña (recuperar acceso al panel)';

    public function handle(): int
    {
        if ($this->option('listar')) {
            return $this->listar();
        }

        $email = strtolower(trim((string) ($this->argument('email') ?: $this->ask('Correo del administrador'))));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Ese correo no es válido.');

            return self::FAILURE;
        }

        // La contraseña se pide oculta para que no quede en el historial de la terminal.
        // Ocultarla requiere proc_open; en Hostinger está deshabilitado y se ve al escribir.
        $oculta = function_exists('proc_open');
        if (! $oculta) {
            $this->warn('Este servidor no permite ocultar lo que escribes: la contraseña se verá en pantalla.');
            $this->warn('No copies ni compartas esta salida de la terminal.');
        }
        $clave = (string) $this->secret('Nueva contraseña (mínimo 10 caracteres'.($oculta ? ', no se ve al escribir)' : ')'));
        if (mb_strlen($clave) < 10) {
            $this->error('La contraseña debe tener al menos 10 caracteres.');

            return self::FAILURE;
        }
        if ($clave !== (string) $this->secret('Repite la contraseña')) {
            $this->error('Las contraseñas no coinciden. No se cambió nada.');

            return self::FAILURE;
        }

        $user = User::where('email', $email)->first();
        $nuevo = ! $user;
        if ($nuevo) {
            $user = new User(['email' => $email, 'name' => (string) $this->option('nombre')]);
        } elseif ($user->isDj()) {
            $this->warn('Esta cuenta es de un DJ: al volverla administrador deja de ver su panel de DJ.');
            if (! $this->confirm('¿Continuar?', false)) {
                return self::FAILURE;
            }
        }

        $user->password = $clave;
        $user->role = 'admin';
        $user->is_admin = true;
        $user->save();

        $this->info($nuevo
            ? "Administrador creado: {$email}"
            : "Listo: {$email} ahora es administrador y tiene la contraseña nueva.");
        $this->line('Entra en ' . url('/entrar') . ' y luego ve a /admin.');

        return self::SUCCESS;
    }

    private function listar(): int
    {
        $admins = User::where('role', 'admin')->orWhere('is_admin', true)->orderBy('id')->get(['id', 'name', 'email']);
        if ($admins->isEmpty()) {
            $this->warn('No hay ningún administrador. Crea uno con: php artisan admin:crear tu@correo.com');

            return self::SUCCESS;
        }
        $this->table(['ID', 'Nombre', 'Correo'], $admins->map(fn ($u) => [$u->id, $u->name, $u->email])->all());

        return self::SUCCESS;
    }
}
