<?php

namespace App\Models;

use App\Enums\ClientStatusEnum;
use App\Enums\MembershipStatusEnum;
use Carbon\CarbonInterface;
use Database\Factories\MembershipFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Membresía: el contrato que une a un cliente con un plan durante un período.
 *
 * Controla el acceso físico al gimnasio (estado) y las clases que le quedan
 * (creditos_disponibles), independientemente de si el cliente pagó.
 */
#[Fillable([
    'client_id',
    'plan_id',
    'fecha_inicio',
    'fecha_vencimiento',
    'fin_ciclo_actual',
    'estado',
    'creditos_disponibles',
])]
class Membership extends Model
{
    /** @use HasFactory<MembershipFactory> */
    use HasFactory;

    /**
     * Registra los eventos del modelo: al crear una membresía sin créditos copia los del plan, y
     * cada vez que una membresía se guarda o se borra recalcula el vencimiento de su cliente.
     *
     * Precondiciones:
     * - Al crear la membresía, plan_id apunta a un plan existente (aunque esté dado de baja).
     * - Los eventos del modelo están activos. DatabaseSeeder usa WithoutModelEvents, así que
     *   un seeder de membresías debe cargar creditos_disponibles a mano.
     *
     * Postcondiciones:
     * - Toda membresía creada sin creditos_disponibles queda con los creditos_otorgados de su plan.
     * - Si se indicó creditos_disponibles al crearla, se respeta ese valor.
     * - Editar una membresía existente no vuelve a copiar los créditos.
     * - Si plan_id no existe, la creación falla con ModelNotFoundException y no se guarda nada.
     * - Después de crear, editar o borrar una membresía (también al dar cortesía o renovar), el
     *   cliente queda con fecha_vencimiento recalculada (ver Client::syncFechaVencimiento()).
     * - Los cambios masivos por consulta (como el comando de vencimientos, que solo cambia el
     *   estado a En pausa) no disparan estos eventos; no hace falta porque no cambian fechas
     *   ni cierran membresías.
     */
    protected static function booted(): void
    {
        // Se ejecuta justo antes de insertar una membresía nueva en la base.
        static::creating(function (Membership $membership): void {
            // Si ya trae créditos cargados, no los pisa.
            if ($membership->creditos_disponibles !== null) {
                // Sale sin cambiar nada.
                return;
            }

            // Busca el plan (incluso si fue dado de baja) y falla si no existe.
            $plan = Plan::withTrashed()->findOrFail($membership->plan_id);
            // Copia los créditos que otorga el plan como créditos iniciales de la membresía.
            $membership->creditos_disponibles = $plan->creditos_otorgados;
        });

        // Después de guardar (crear o editar) una membresía, actualiza el vencimiento del cliente.
        static::saved(function (Membership $membership): void {
            // Recalcula a partir de todas sus membresías.
            $membership->client->syncFechaVencimiento();
        });

        // Después de borrar una membresía, actualiza el vencimiento del cliente sin ella.
        static::deleted(function (Membership $membership): void {
            // Recalcula a partir de las membresías que le quedan.
            $membership->client->syncFechaVencimiento();
        });
    }

    /**
     * Define cómo se convierten las columnas al leerlas y escribirlas desde el modelo.
     *
     * Precondiciones:
     * - fecha_inicio, fecha_vencimiento y fin_ciclo_actual guardan fechas (Y-m-d); la última puede ser null.
     * - estado guarda uno de los valores de MembershipStatusEnum
     *   (entrenando, en_pausa, activo_flex, vencida).
     *
     * Postcondiciones:
     * - Las fechas se leen como objetos Carbon.
     * - $membership->estado devuelve un caso de MembershipStatusEnum, y al asignarle un caso
     *   se guarda su valor de texto.
     * - creditos_disponibles se lee como int.
     * - Si la base tiene un estado que no existe en el enum, leerlo lanza un ValueError.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        // Devuelve el mapa "columna => tipo" que Eloquent aplica automáticamente.
        return [
            // Fecha de inicio como fecha (Carbon).
            'fecha_inicio' => 'date',
            // Fecha de vencimiento como fecha (Carbon).
            'fecha_vencimiento' => 'date',
            // Último día del mes en curso si hay meses adelantados (null si no los hay).
            'fin_ciclo_actual' => 'date',
            // Estado como el enum MembershipStatusEnum en lugar de texto suelto.
            'estado' => MembershipStatusEnum::class,
            // Créditos restantes como número entero.
            'creditos_disponibles' => 'integer',
        ];
    }

    /**
     * Filtra las membresías a las que se les puede imputar un pago (activas o pausadas).
     *
     * Precondiciones:
     * - Se usa como Membership::query()->acceptingPayments() o $client->memberships()->acceptingPayments().
     *
     * Postcondiciones:
     * - La consulta solo trae membresías cuyo estado cumple MembershipStatusEnum::acceptsPayments()
     *   (hoy: todas menos las vencidas).
     * - No ejecuta la consulta ni modifica datos.
     *
     * @param  Builder<Membership>  $query  Consulta a la que se agrega el filtro.
     */
    #[Scope]
    protected function acceptingPayments(Builder $query): void
    {
        // Se queda con los estados que admiten pagos; la regla vive en el enum para no repetirla.
        $query->whereIn('estado', MembershipStatusEnum::payableCases());
    }

    /**
     * Cliente dueño de la membresía.
     *
     * Precondiciones:
     * - client_id apunta a un cliente existente (la clave foránea lo garantiza).
     *
     * Postcondiciones:
     * - Devuelve la relación "la membresía pertenece a un cliente", sin ejecutar la consulta.
     * - Incluye clientes dados de baja: $membership->client nunca es null por una baja lógica.
     * - No modifica datos.
     *
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        // Une memberships.client_id con clients.id.
        return $this->belongsTo(Client::class)
            // Incluye clientes dados de baja para no perder el historial.
            ->withTrashed();
    }

    /**
     * Plan contratado en la membresía.
     *
     * Precondiciones:
     * - plan_id apunta a un plan existente (la clave foránea lo garantiza).
     *
     * Postcondiciones:
     * - Devuelve la relación "la membresía pertenece a un plan", sin ejecutar la consulta.
     * - Incluye planes dados de baja: el historial sigue mostrando qué plan tenía.
     * - No modifica datos.
     *
     * @return BelongsTo<Plan, $this>
     */
    public function plan(): BelongsTo
    {
        // Une memberships.plan_id con plans.id.
        return $this->belongsTo(Plan::class)
            // Incluye planes dados de baja para no perder el historial.
            ->withTrashed();
    }

    /**
     * Pagos imputados a esta membresía.
     *
     * Precondiciones:
     * - Existe la tabla payments con la columna membership_id.
     *
     * Postcondiciones:
     * - Devuelve la relación "una membresía tiene muchos pagos", sin ejecutar la consulta.
     * - $membership->payments devuelve una colección (vacía si todavía no se pagó).
     * - No modifica datos.
     *
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        // Busca en payments las filas cuyo membership_id es el id de esta membresía.
        return $this->hasMany(Payment::class);
    }

    /**
     * Asistencias registradas con esta membresía (cada una le descontó un crédito).
     *
     * Precondiciones:
     * - Existe la tabla attendances con la columna membership_id.
     *
     * Postcondiciones:
     * - Devuelve la relación "una membresía tiene muchas asistencias", sin ejecutar la consulta.
     * - No modifica datos.
     *
     * @return HasMany<Attendance, $this>
     */
    public function attendances(): HasMany
    {
        // Busca en attendances las filas cuyo membership_id es el id de esta membresía.
        return $this->hasMany(Attendance::class);
    }

    /**
     * Filtra las membresías que terminaron su ciclo y esperan la renovación.
     *
     * Precondiciones:
     * - Ninguna.
     *
     * Postcondiciones:
     * - La consulta queda limitada a las membresías no vencidas que están En pausa o Activo flex,
     *   o cuya fecha_vencimiento es anterior a hoy. Es la misma regla de hasCompletedCycle().
     * - No ejecuta la consulta ni modifica datos.
     *
     * @param  Builder<Membership>  $query  Consulta de membresías.
     */
    #[Scope]
    protected function completedCycle(Builder $query): void
    {
        // Nunca las cerradas: a esas se les crea una membresía nueva.
        $query->where('estado', '!=', MembershipStatusEnum::Vencida)
            // Y además, alguna de las señales de ciclo terminado.
            ->where(fn (Builder $query): Builder => $query
                // Pausada por el cierre de ciclo o habilitada por cortesía.
                ->whereIn('estado', [MembershipStatusEnum::EnPausa, MembershipStatusEnum::ActivoFlex])
                // O con la fecha ya pasada (todavía no corrió el cierre de la madrugada).
                ->orWhereDate('fecha_vencimiento', '<', today()));
    }

    /**
     * Indica si la membresía terminó su ciclo y espera la renovación.
     *
     * Precondiciones:
     * - Ninguna.
     *
     * Postcondiciones:
     * - Devuelve false si está Vencida (cerrada).
     * - Devuelve true si está En pausa o Activo flex, o si su fecha_vencimiento es anterior a hoy.
     * - Devuelve false si está Entrenando y todavía no venció (el día del vencimiento inclusive).
     * - No modifica nada.
     *
     * @return bool true si le toca renovar.
     */
    public function hasCompletedCycle(): bool
    {
        // Una membresía cerrada no se renueva.
        if ($this->estado === MembershipStatusEnum::Vencida) {
            // No aplica.
            return false;
        }

        // Pausada, con cortesía o con la fecha pasada: terminó su ciclo.
        return in_array($this->estado, [MembershipStatusEnum::EnPausa, MembershipStatusEnum::ActivoFlex], true)
            || $this->fecha_vencimiento->isBefore(today());
    }

    /**
     * Inicia un ciclo (mes) nuevo en la misma membresía: es la renovación.
     *
     * La llama Client::registerPayment() cuando se cobra una membresía con el ciclo terminado,
     * y el comando memberships:renew-credits como red de seguridad.
     *
     * Precondiciones:
     * - La membresía existe en la base y no está vencida (MembershipStatusEnum::Vencida).
     * - $inicio es el primer día del ciclo nuevo (normalmente, el día del pago).
     *
     * Postcondiciones:
     * - fecha_inicio = $inicio y fecha_vencimiento = un mes después (si ese día no existe en el
     *   mes siguiente, el último día de ese mes: del 31/01 al 28/02).
     * - estado = Entrenando.
     * - creditos_disponibles = creditos_otorgados del plan. No arrastra el saldo anterior: ni los
     *   créditos que sobraron ni los que quedó debiendo.
     * - fin_ciclo_actual = null: el ciclo nuevo no tiene meses adelantados.
     * - El cliente de la membresía queda en estado Entrenando y con fecha_vencimiento recalculada.
     * - Los cambios de la membresía y del cliente se guardan juntos (si uno falla, no queda
     *   ninguno) y quedan también en esta instancia.
     * - Si la membresía está vencida, lanza la excepción y no guarda nada.
     *
     * @param  CarbonInterface  $inicio  Primer día del ciclo nuevo.
     *
     * @throws InvalidArgumentException Si la membresía está vencida.
     */
    public function renewCycle(CarbonInterface $inicio): void
    {
        // Una membresía cerrada no se reabre: se le crea una nueva al cliente.
        if ($this->estado === MembershipStatusEnum::Vencida) {
            // Corta sin guardar nada.
            throw new InvalidArgumentException('La membresía está vencida; creale una nueva.');
        }

        // Guarda membresía y cliente en una transacción: o cambian los dos o ninguno.
        DB::transaction(function () use ($inicio): void {
            // Actualiza la membresía (al guardarse, recalcula el vencimiento del cliente).
            $this->update([
                // Primer día del mes nuevo.
                'fecha_inicio' => $inicio->toDateString(),
                // Un mes después, sin pasarse al mes siguiente si el día no existe.
                'fecha_vencimiento' => $inicio->copy()->addMonthNoOverflow()->toDateString(),
                // Arranca sin meses adelantados.
                'fin_ciclo_actual' => null,
                // Vuelve al estado normal.
                'estado' => MembershipStatusEnum::Entrenando,
                // Recarga los créditos del plan (incluye planes dados de baja).
                'creditos_disponibles' => $this->plan->creditos_otorgados,
            ]);

            // El cliente queda al día.
            $this->client->update(['estado' => ClientStatusEnum::Entrenando]);
        });
    }

    /**
     * Suma un mes pagado por adelantado, sin tocar el mes en curso.
     *
     * La llama Client::registerPayment() cuando el socio paga el mes siguiente antes de vencer.
     *
     * Precondiciones:
     * - La membresía existe en la base y sigue en su ciclo (ver hasCompletedCycle()).
     *
     * Postcondiciones:
     * - fecha_vencimiento se corre un mes desde el vencimiento que tenía, no desde hoy: el socio
     *   no pierde los días que le quedaban.
     * - fin_ciclo_actual guarda cuándo termina el mes en curso. Si ya había un mes adelantado, no
     *   cambia: el nuevo se suma detrás.
     * - Los créditos no cambian todavía: se reinician cuando empieza el mes nuevo (ver
     *   startPrepaidCycles()).
     * - El cliente queda con fecha_vencimiento recalculada (evento saved).
     * - Si la membresía ya terminó su ciclo o está vencida, lanza la excepción y no guarda nada.
     *
     * @throws InvalidArgumentException Si la membresía no está en curso.
     */
    public function prepayNextCycle(): void
    {
        // Solo se adelanta un mes sobre una membresía en curso; si terminó, corresponde renewCycle().
        if ($this->estado === MembershipStatusEnum::Vencida || $this->hasCompletedCycle()) {
            // Corta sin guardar nada.
            throw new InvalidArgumentException('La membresía no está en curso: no se le puede adelantar un mes.');
        }

        // Guarda los dos cambios juntos.
        $this->update([
            // Fin del mes en curso: el que ya estaba anotado o, si no hay meses adelantados, el vencimiento actual.
            'fin_ciclo_actual' => ($this->hasPrepaidCycle() ? $this->fin_ciclo_actual : $this->fecha_vencimiento)->toDateString(),
            // Un mes más desde el vencimiento, sin pasarse al mes siguiente si el día no existe.
            'fecha_vencimiento' => $this->fecha_vencimiento->copy()->addMonthNoOverflow()->toDateString(),
        ]);
    }

    /**
     * Indica si después del mes en curso hay al menos un mes ya pagado.
     *
     * Precondiciones:
     * - Ninguna.
     *
     * Postcondiciones:
     * - Devuelve true si fin_ciclo_actual está cargada y es anterior a fecha_vencimiento.
     * - Devuelve false si no hay meses adelantados, o si el vencimiento se acortó a mano y ya no los cubre.
     * - No modifica nada.
     *
     * @return bool true si tiene un mes adelantado.
     */
    public function hasPrepaidCycle(): bool
    {
        // Tiene que quedar tiempo pago después del fin del mes en curso.
        return $this->fin_ciclo_actual !== null && $this->fin_ciclo_actual->isBefore($this->fecha_vencimiento);
    }

    /**
     * Texto que avisa cuándo se reinician los créditos de un socio que pagó por adelantado.
     *
     * Precondiciones:
     * - La membresía tiene plan (aunque esté dado de baja).
     *
     * Postcondiciones:
     * - Devuelve, por ejemplo, "El 06/02/2027 se reinician a 12.".
     * - Devuelve null si no hay un mes adelantado o si el plan es libre (999 créditos o más).
     * - No modifica nada.
     *
     * @return string|null Aviso, o null si no corresponde.
     */
    public function creditsResetNotice(): ?string
    {
        // Sin mes adelantado, o con pase libre, no hay nada que avisar.
        if (! $this->hasPrepaidCycle() || $this->plan->creditos_otorgados >= 999) {
            // No muestra texto.
            return null;
        }

        // El reinicio corre la madrugada siguiente al último día del mes en curso.
        return "El {$this->fin_ciclo_actual->copy()->addDay()->format('d/m/Y')} se reinician a {$this->plan->creditos_otorgados}.";
    }

    /**
     * Inicia el mes pagado por adelantado cuando el mes en curso ya terminó.
     *
     * La llama todas las madrugadas el comando memberships:renew-credits.
     *
     * Precondiciones:
     * - La membresía existe en la base.
     *
     * Postcondiciones:
     * - Si el mes en curso terminó antes de hoy y hay un mes adelantado: fecha_inicio = primer día
     *   del mes nuevo y creditos_disponibles = los del plan. No arrastra el saldo anterior: ni los
     *   créditos que sobraron ni los que quedó debiendo.
     * - fin_ciclo_actual pasa al fin del mes que arranca si queda otro mes completo detrás; si no, null.
     * - Si pasó más de un mes sin correr (servidor caído), se pone al día con el mes que corresponde a hoy.
     * - No cambia fecha_vencimiento ni el estado.
     * - Si no corresponde iniciar nada, no guarda y devuelve false. Correrlo otra vez no cambia nada más.
     *
     * @return bool true si inició un mes.
     */
    public function startPrepaidCycles(): bool
    {
        // Todavía no inició ninguno.
        $started = false;

        // Avanza de a un mes mientras el mes en curso haya terminado y el siguiente esté pago.
        while ($this->hasPrepaidCycle() && $this->fin_ciclo_actual->isBefore(today())) {
            // El mes nuevo arranca donde terminó el anterior.
            $inicio = $this->fin_ciclo_actual->copy();
            // Y termina un mes después.
            $fin = $inicio->copy()->addMonthNoOverflow();

            // Prepara los cambios (se guardan una sola vez, al final).
            $this->fill([
                // Primer día del mes que arranca.
                'fecha_inicio' => $inicio->toDateString(),
                // Solo queda anotado si detrás hay otro mes completo; unos días sueltos no reinician créditos.
                'fin_ciclo_actual' => $fin->copy()->addMonthNoOverflow()->lessThanOrEqualTo($this->fecha_vencimiento) ? $fin->toDateString() : null,
                // Créditos del plan, sin arrastrar el saldo.
                'creditos_disponibles' => $this->plan->creditos_otorgados,
            ]);
            // Anota que hubo cambios.
            $started = true;
        }

        // Guarda solo si inició un mes.
        if ($started) {
            // Guarda y recalcula el vencimiento del cliente (evento saved).
            $this->save();
        }

        // Informa si hizo algo.
        return $started;
    }

    /**
     * Indica si lo más probable es que el próximo pago sea el del mes siguiente.
     *
     * Solo sirve para dejar marcada una opción al cobrar; quien cobra la puede cambiar.
     *
     * Precondiciones:
     * - La membresía existe en la base.
     *
     * Postcondiciones:
     * - Devuelve false si la membresía ya terminó su ciclo o está vencida: no hay mes que adelantar.
     * - Devuelve true si ya tiene algún pago (el mes en curso está pago) o si vence dentro de los
     *   próximos 7 días (por ejemplo, un socio importado, que no tiene pagos cargados).
     * - Devuelve false en otro caso: es una membresía recién creada que todavía no se cobró.
     * - No modifica nada.
     *
     * @return bool true si conviene sugerir "Próximo mes".
     */
    public function suggestsPrepayment(): bool
    {
        // Terminada o cerrada: el pago no es un adelanto.
        if ($this->estado === MembershipStatusEnum::Vencida || $this->hasCompletedCycle()) {
            // No aplica.
            return false;
        }

        // Está por vencer, o el mes en curso ya se cobró.
        return $this->fecha_vencimiento->lessThanOrEqualTo(today()->addDays(7)) || $this->payments()->exists();
    }

    /**
     * Da cortesía: habilita la membresía por confianza del dueño (Activo flex), sin fecha de fin.
     *
     * Precondiciones:
     * - La membresía existe en la base y no está vencida (MembershipStatusEnum::Vencida).
     *
     * Postcondiciones:
     * - estado = ActivoFlex: el socio puede escanear y entrar aunque su fecha haya terminado.
     * - No cambia fecha_vencimiento ni los créditos.
     * - El cliente de la membresía queda en estado Activo temporal.
     * - La cortesía no termina sola (el cierre de ciclo de la madrugada no toca Activo flex):
     *   termina cuando el socio renueva (ver renewCycle()) o cuando el dueño le cambia el estado.
     * - Los cambios de la membresía y del cliente se guardan juntos (si uno falla, no queda ninguno)
     *   y quedan también en esta instancia.
     * - Si la membresía está vencida, lanza la excepción y no guarda nada.
     *
     * @throws InvalidArgumentException Si la membresía está vencida.
     */
    public function grantCourtesy(): void
    {
        // Una membresía cerrada no se reabre con cortesía: se le crea una nueva al cliente.
        if ($this->estado === MembershipStatusEnum::Vencida) {
            // Corta sin guardar nada.
            throw new InvalidArgumentException('La membresía está vencida; creale una nueva.');
        }

        // Guarda membresía y cliente en una transacción: o cambian los dos o ninguno.
        DB::transaction(function (): void {
            // Habilitada por cortesía del dueño.
            $this->update(['estado' => MembershipStatusEnum::ActivoFlex]);

            // El cliente pasa a Activo temporal: puede entrar aunque todavía no renovó.
            $this->client->update(['estado' => ClientStatusEnum::ActivoTemporal]);
        });
    }
}
