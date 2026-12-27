<?php

namespace App\Console\Commands;

use App\Enums\ClientStatusEnum;
use App\Enums\MembershipStatusEnum;
use App\Models\Client;
use App\Models\Plan;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

#[Signature('clients:import
    {archivo : Ruta del CSV, en UTF-8 y separado por comas}
    {--plan=* : Equivalencia entre el plan del CSV y el del sistema, por ejemplo --plan="3_por_semana=3 días"}
    {--dry-run : Muestra qué pasaría, sin guardar nada}')]
#[Description('Importa socios desde un CSV, con su membresía y su vencimiento')]
class ImportClients extends Command
{
    /** Columnas que el CSV tiene que traer (el orden no importa; las demás se ignoran). */
    private const array COLUMNS = ['dni', 'apellido', 'nombre', 'plan', 'vencimiento', 'celular', 'email', 'fecha_nacimiento'];

    /** @var list<array{int, string, string}> Avisos para mostrar al final: fila, socio y detalle. */
    private array $notices = [];

    /**
     * Importa los socios del CSV.
     *
     * Precondiciones:
     * - Las migraciones están corridas y los planes ya están cargados.
     * - El CSV tiene encabezado con las columnas de COLUMNS, y las fechas en formato aaaa-mm-dd.
     *
     * Postcondiciones:
     * - Cada fila con DNI, nombre y apellido válidos crea un cliente. Las que no los tienen se
     *   informan y no se importan.
     * - Un DNI que ya existe (también dado de baja o repetido en el CSV) se saltea sin tocarlo, así
     *   que correrlo dos veces no duplica a nadie.
     * - Un celular, email o nacimiento vacío o inválido queda sin cargar y se informa.
     * - Con plan reconocido y vencimiento válido, el cliente queda con una membresía que empezó un
     *   mes antes de vencer, con los créditos completos del plan: Entrenando, o En pausa si ya
     *   venció. Si no, queda Inactivo y sin membresía, y se informa.
     * - No registra pagos ni da permisos de aviso: el CSV no dice cuándo ni cómo se pagó, ni si
     *   el socio aceptó.
     * - Todo corre en una transacción: si algo falla, no queda nada a medias.
     * - Con --dry-run hace el mismo recorrido y lo deshace.
     *
     * @return int Command::SUCCESS, o Command::FAILURE si no se pudo leer el archivo o las opciones.
     */
    public function handle(): int
    {
        // Filas del archivo, o null si no se pudo leer (ya mostró el motivo).
        $rows = $this->readRows((string) $this->argument('archivo'));
        // Planes por clave, o null si una equivalencia está mal (ya mostró el motivo).
        $plans = $rows === null ? null : $this->resolvePlans();

        if ($rows === null || $plans === null) {
            return self::FAILURE;
        }

        // Cuenta los resultados de cada tipo.
        $totals = ['importados' => 0, 'sin_membresia' => 0, 'salteados' => 0, 'invalidos' => 0];

        // Transacción a mano para poder deshacerla en la simulación.
        DB::beginTransaction();

        try {
            foreach ($rows as $line => $row) {
                // Importa la fila y suma su resultado.
                $result = $this->importRow($line, $row, $plans);
                $totals[$result]++;
            }
        } catch (\Throwable $exception) {
            // Un error inesperado deshace todo.
            DB::rollBack();

            throw $exception;
        }

        // La simulación se deshace; la importación real se confirma.
        $this->option('dry-run') ? DB::rollBack() : DB::commit();

        // Detalle de lo que hay que revisar.
        if ($this->notices !== []) {
            $this->table(['Fila', 'Socio', 'Aviso'], $this->notices);
        }

        $this->info(sprintf(
            'Socios importados: %d (%d sin membresía). DNI ya existentes: %d. Filas inválidas: %d.',
            $totals['importados'] + $totals['sin_membresia'],
            $totals['sin_membresia'],
            $totals['salteados'],
            $totals['invalidos'],
        ));

        if ($this->option('dry-run')) {
            $this->warn('Simulación: no se guardó nada.');
        }

        return self::SUCCESS;
    }

    /**
     * Lee el CSV.
     *
     * Postcondiciones:
     * - Devuelve las filas como "columna => valor sin espacios", con el número de registro como
     *   clave (el encabezado es el 1). Saltea las filas vacías.
     * - Si el archivo no se puede leer o le faltan columnas, muestra el error y devuelve null.
     *
     * @return array<int, array<string, string>>|null
     */
    private function readRows(string $path): ?array
    {
        if (! is_file($path) || ! is_readable($path)) {
            $this->error("No se puede leer el archivo: {$path}");

            return null;
        }

        $file = fopen($path, 'r');
        // Encabezado, sin la marca invisible (BOM) que agrega Excel.
        $header = array_map(
            fn (?string $name): string => Str::lower(trim(str_replace("\u{FEFF}", '', (string) $name))),
            fgetcsv($file, escape: '') ?: [],
        );

        // Sin todas las columnas no se importa nada.
        if ($missing = array_diff(self::COLUMNS, $header)) {
            fclose($file);
            $this->error('Al CSV le faltan columnas: '.implode(', ', $missing).'.');

            return null;
        }

        $rows = [];

        for ($line = 2; ($values = fgetcsv($file, escape: '')) !== false; $line++) {
            // Una línea en blanco llega como [null].
            if ($values === [null]) {
                continue;
            }

            // Empareja cada columna con su valor; si faltan valores al final, quedan vacíos.
            foreach ($header as $index => $name) {
                $rows[$line][$name] = trim((string) ($values[$index] ?? ''));
            }
        }

        fclose($file);

        return $rows;
    }

    /**
     * Arma el diccionario de planes del CSV a planes del sistema.
     *
     * Postcondiciones:
     * - Cada plan vigente se reconoce por su nombre sin mayúsculas, acentos ni espacios
     *   ("Pase libre" => "pase_libre"), más las equivalencias de --plan.
     * - Si una equivalencia está mal escrita o su plan no existe, muestra el error y devuelve null.
     *
     * @return Collection<string, Plan>|null
     */
    private function resolvePlans(): ?Collection
    {
        // Planes vigentes por nombre simplificado.
        $byName = Plan::query()->get()->keyBy(fn (Plan $plan): string => Str::slug($plan->nombre, '_'));
        $plans = collect($byName->all());

        foreach ($this->option('plan') as $equivalence) {
            // "3_por_semana=3 días" => nombre en el CSV y nombre en el sistema.
            [$from, $to] = array_pad(explode('=', $equivalence, 2), 2, '');
            $plan = $byName->get(Str::slug($to, '_'));

            if (blank($from) || $plan === null) {
                $this->error("Equivalencia de plan inválida: {$equivalence}. Planes: ".$byName->pluck('nombre')->implode(', ').'.');

                return null;
            }

            $plans->put(Str::slug($from, '_'), $plan);
        }

        return $plans;
    }

    /**
     * Importa una fila (ver las postcondiciones de handle()).
     *
     * @param  array<string, string>  $row
     * @param  Collection<string, Plan>  $plans
     * @return string Clave del total que hay que sumar.
     */
    private function importRow(int $line, array $row, Collection $plans): string
    {
        // Cómo se nombra al socio en los avisos.
        $name = trim("{$row['apellido']}, {$row['nombre']}", ', ');
        $notice = function (string $message) use ($line, $name): void {
            $this->notices[] = [$line, $name, $message];
        };

        // El DNI se guarda solo con dígitos.
        $dni = Client::normalizeDni($row['dni']);

        // Sin estos datos no hay socio posible.
        if (! preg_match('/^\d{7,8}$/', $dni) || $row['nombre'] === '' || $row['apellido'] === '') {
            $notice('No se importó: falta el nombre, el apellido o un DNI válido');

            return 'invalidos';
        }

        // Ya cargado: no se pisa lo que haya en el sistema.
        if (Client::withTrashed()->where('dni', $dni)->exists()) {
            $notice('Salteado: ese DNI ya existe');

            return 'salteados';
        }

        // Celular en el formato único.
        $cel = Client::normalizeCel($row['celular']);

        if ($cel === null) {
            $notice($row['celular'] === '' ? 'Sin celular' : 'Celular inválido, quedó sin cargar');
        }

        // Email en minúsculas, si es válido y no lo usa otro socio.
        $email = Str::lower($row['email']) ?: null;

        if ($email === null) {
            $notice('Sin email');
        } elseif (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $notice('Email inválido, quedó sin cargar');
            $email = null;
        } elseif (Client::withTrashed()->whereRaw('lower(email) = ?', [$email])->exists()) {
            $notice('El email ya es de otro socio, quedó sin cargar');
            $email = null;
        }

        // Nacimiento, si es una fecha real y no es futura.
        $birthDate = $this->parseDate($row['fecha_nacimiento']);

        if ($birthDate === null || $birthDate->isFuture()) {
            $notice('Sin fecha de nacimiento');
            $birthDate = null;
        }

        $client = Client::create([
            'dni' => $dni,
            'nombre' => $row['nombre'],
            'apellido' => $row['apellido'],
            'fecha_nacimiento' => $birthDate?->toDateString(),
            'cel' => $cel,
            'email' => $email,
            'estado' => ClientStatusEnum::Inactivo,
        ]);

        $plan = $plans->get(Str::slug($row['plan'], '_'));
        $expiration = $this->parseDate($row['vencimiento']);

        // Sin plan o sin vencimiento no se puede armar la membresía.
        if ($plan === null || $expiration === null) {
            $notice($plan === null
                ? "Quedó sin membresía: plan \"{$row['plan']}\" desconocido (vencimiento {$row['vencimiento']})"
                : 'Quedó sin membresía: vencimiento vacío o inválido');

            return 'sin_membresia';
        }

        // Misma lógica que el alta del panel; el ciclo dura un mes.
        $membership = $client->startMembership($plan, $expiration->copy()->subMonthNoOverflow(), $expiration);

        // Ya vencida: queda como la dejaría el cierre de ciclos de la madrugada.
        if ($expiration->isBefore(today())) {
            $membership->update(['estado' => MembershipStatusEnum::EnPausa]);
            $client->update(['estado' => ClientStatusEnum::EnPausa]);
        }

        return 'importados';
    }

    /**
     * Interpreta una fecha aaaa-mm-dd.
     *
     * @return Carbon|null La fecha, o null si está vacía, tiene otro formato o no existe (31/02).
     */
    private function parseDate(string $value): ?Carbon
    {
        return Carbon::hasFormat($value, 'Y-m-d') && checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4))
            ? Carbon::createFromFormat('!Y-m-d', $value)
            : null;
    }
}
