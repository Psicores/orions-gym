<?php

namespace App\Console\Commands;

use App\Enums\UserRoleEnum;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

#[Signature('staff:create-admin {--name= : Nombre a mostrar} {--email= : Email con el que va a ingresar}')]
#[Description('Crea una cuenta de administrador del panel (pide la contraseña sin mostrarla)')]
class CreateStaffAdmin extends Command
{
    /**
     * Crea una cuenta de administrador del panel desde la consola del servidor.
     *
     * Sirve para dejar la primera cuenta en una base vacía sin cargar nada más (a diferencia de
     * "php artisan db:seed", que también carga los planes base) y sin dejar la contraseña escrita
     * en el .env ni en el historial de la consola.
     *
     * Precondiciones:
     * - Se corre desde la consola del servidor (quien la corre ya tiene acceso al servidor).
     * - Las migraciones están corridas.
     *
     * Postcondiciones:
     * - Pide el nombre y el email (salvo que lleguen con --name y --email) y la contraseña dos
     *   veces, sin mostrarla.
     * - Si los datos son válidos: crea la cuenta con rol Administrador y el email marcado como
     *   verificado (puede entrar al panel en el momento), informa el email y termina con éxito.
     * - El email no puede estar usado por otra cuenta, tampoco por una dada de baja.
     * - La contraseña tiene al menos 8 caracteres, con letras y números, como en el panel.
     * - Si algo no es válido, muestra cada error y termina con falla sin crear nada.
     *
     * @return int Command::SUCCESS o Command::FAILURE.
     */
    public function handle(): int
    {
        // Nombre: el de la opción o el que se escriba.
        $name = trim((string) ($this->option('name') ?? $this->ask('Nombre')));
        // Email: el de la opción o el que se escriba, sin espacios y en minúsculas.
        $email = mb_strtolower(trim((string) ($this->option('email') ?? $this->ask('Email'))));
        // Contraseña, sin mostrarla en pantalla.
        $password = (string) $this->secret('Contraseña (al menos 8 caracteres, con letras y números)');
        // Repetición, para evitar errores de tipeo.
        $confirmation = (string) $this->secret('Repetí la contraseña');

        // Valida todo junto, con los mismos criterios que el alta de personal del panel.
        $validator = Validator::make(
            // Datos a validar.
            ['nombre' => $name, 'email' => $email, 'contraseña' => $password, 'contraseña_confirmation' => $confirmation],
            [
                // Obligatorio y de largo razonable.
                'nombre' => ['required', 'string', 'max:255'],
                // Email válido y libre (withTrashed: también entre las cuentas dadas de baja).
                'email' => ['required', 'email', 'max:255', function (string $attribute, string $value, \Closure $fail): void {
                    // Busca otra cuenta con ese email, aunque esté dada de baja.
                    if (User::withTrashed()->where('email', $value)->exists()) {
                        // Rechaza el email repetido.
                        $fail('Ya hay una cuenta con ese email (puede estar dada de baja).');
                    }
                }],
                // Misma regla que el panel, y repetida igual.
                'contraseña' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
            ],
        );

        // Con errores no crea nada.
        if ($validator->fails()) {
            // Muestra cada error en un renglón.
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            // Termina con falla.
            return self::FAILURE;
        }

        // Crea la cuenta (el cast del modelo guarda la contraseña hasheada).
        $user = User::query()->create([
            // Nombre a mostrar.
            'name' => $name,
            // Email de ingreso.
            'email' => $email,
            // Contraseña en texto plano: el cast "hashed" la guarda hasheada.
            'password' => $password,
            // Administrador: ve y hace todo en el panel.
            'role' => UserRoleEnum::Admin,
        ]);
        // Email verificado: requisito para entrar al panel (User::canAccessPanel). No está en Fillable.
        $user->forceFill(['email_verified_at' => now()])->save();

        // Confirma con qué entra.
        $this->info("Administrador creado: {$user->email}. Ya puede entrar en /ingresar.");

        // Termina con éxito.
        return self::SUCCESS;
    }
}
