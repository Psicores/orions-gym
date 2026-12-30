<?php

namespace App\Models;

use App\Enums\ClientStatusEnum;
use App\Enums\MembershipStatusEnum;
use App\Services\Kiosk\SaleQuote;
use Carbon\CarbonInterface;
use Database\Factories\MembershipFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Membresía: el contrato que une a un cliente con un plan durante un período.
 *
 * Controla el acceso físico al gimnasio (estado) y las clases que le quedan
 * (creditos_disponibles), independientemente de si el cliente pagó.
 *
 * Si el socio paga la cuota en partes, saldo_pendiente es lo que le falta y saldo_vence la fecha en
 * la que quedó en pagarlo. Deber un saldo no le impide entrar.
 */
#[Fillable([
    'client_id',
    'plan_id',
    'fecha_inicio',
    'fecha_vencimiento',
    'fin_ciclo_actual',
    'estado',
    'creditos_disponibles',
    'saldo_pendiente',
    'saldo_vence',
])]
class Membership extends Model
{
    /** @use HasFactory<MembershipFactory> */
    use HasFactory;

    /**
     * Valores de una membresía nueva: no debe nada.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'saldo_pendiente' => 0,
    ];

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
     * - Una membresía guardada con saldo_pendiente en 0 queda sin saldo_vence.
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

        // Antes de guardar: sin saldo no hay fecha para pagarlo.
        static::saving(function (Membership $membership): void {
            // Saldada, o corregida a 0 desde el panel.
            if ((float) $membership->saldo_pendiente <= 0) {
                // Borra la fecha acordada.
                $membership->saldo_vence = null;
            }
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
     *   (entrenando, en_pausa, activo_flex, congelada, vencida).
     *
     * Postcondiciones:
     * - Las fechas se leen como objetos Carbon.
     * - $membership->estado devuelve un caso de MembershipStatusEnum, y al asignarle un caso
     *   se guarda su valor de texto.
     * - creditos_disponibles se lee como int.
     * - saldo_pendiente se lee como texto con 2 decimales y saldo_vence como Carbon o null.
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
            // Saldo como decimal exacto de 2 posiciones (plata: nunca float).
            'saldo_pendiente' => 'decimal:2',
            // Fecha acordada para pagar el saldo (null si no debe nada).
            'saldo_vence' => 'date',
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
     *   (hoy: todas menos las congeladas y las vencidas).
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
     * Congelamientos de esta membresía (vacaciones, lesiones), del más nuevo al más viejo.
     *
     * Precondiciones:
     * - Existe la tabla membership_freezes con la columna membership_id.
     *
     * Postcondiciones:
     * - Devuelve la relación, sin ejecutar la consulta. No modifica datos.
     *
     * @return HasMany<MembershipFreeze, $this>
     */
    public function freezes(): HasMany
    {
        // Los más nuevos primero.
        return $this->hasMany(MembershipFreeze::class)->latest('desde')->latest('id');
    }

    /**
     * Congelamiento abierto, si la membresía está congelada ahora.
     *
     * Precondiciones:
     * - Existe la tabla membership_freezes.
     *
     * Postcondiciones:
     * - Devuelve la relación; $membership->activeFreeze es el congelamiento sin reanudar, o null.
     * - No modifica datos.
     *
     * @return HasOne<MembershipFreeze, $this>
     */
    public function activeFreeze(): HasOne
    {
        // freeze() no deja abrir dos a la vez, así que hay uno como mucho.
        return $this->hasOne(MembershipFreeze::class)->whereNull('reanudada_el');
    }

    /**
     * Filtra las membresías que terminaron su ciclo y esperan la renovación.
     *
     * Precondiciones:
     * - Ninguna.
     *
     * Postcondiciones:
     * - La consulta queda limitada a las membresías ni vencidas ni congeladas que están En pausa o
     *   Activo flex, o cuya fecha_vencimiento es anterior a hoy. Es la misma regla de
     *   hasCompletedCycle().
     * - No ejecuta la consulta ni modifica datos.
     *
     * @param  Builder<Membership>  $query  Consulta de membresías.
     */
    #[Scope]
    protected function completedCycle(Builder $query): void
    {
        // Nunca las cerradas (se les crea una membresía nueva) ni las congeladas (su fecha todavía
        // no se corrió: se reanudan, no se renuevan).
        $query->whereNotIn('estado', [MembershipStatusEnum::Vencida, MembershipStatusEnum::Congelada])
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
     * - Devuelve false si está Vencida (cerrada) o Congelada (su vencimiento se corre al reanudarla).
     * - Devuelve true si está En pausa o Activo flex, o si su fecha_vencimiento es anterior a hoy.
     * - Devuelve false si está Entrenando y todavía no venció (el día del vencimiento inclusive).
     * - No modifica nada.
     *
     * @return bool true si le toca renovar.
     */
    public function hasCompletedCycle(): bool
    {
        // Una membresía cerrada o congelada no se renueva.
        if (in_array($this->estado, [MembershipStatusEnum::Vencida, MembershipStatusEnum::Congelada], true)) {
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
     * - La membresía existe en la base y no está vencida ni congelada.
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
     * - Si la membresía está vencida o congelada, lanza la excepción y no guarda nada.
     *
     * @param  CarbonInterface  $inicio  Primer día del ciclo nuevo.
     *
     * @throws InvalidArgumentException Si la membresía está vencida o congelada.
     */
    public function renewCycle(CarbonInterface $inicio): void
    {
        // Una membresía cerrada no se reabre: se le crea una nueva al cliente.
        if ($this->estado === MembershipStatusEnum::Vencida) {
            // Corta sin guardar nada.
            throw new InvalidArgumentException('La membresía está vencida; creale una nueva.');
        }

        // Congelada: primero se reanuda, para no perder el registro ni los días.
        if ($this->estado === MembershipStatusEnum::Congelada) {
            // Corta sin guardar nada.
            throw new InvalidArgumentException('La membresía está congelada: primero reanudala.');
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
     * - La membresía existe en la base, no está congelada y sigue en su ciclo (ver hasCompletedCycle()).
     *
     * Postcondiciones:
     * - fecha_vencimiento se corre un mes desde el vencimiento que tenía, no desde hoy: el socio
     *   no pierde los días que le quedaban.
     * - fin_ciclo_actual guarda cuándo termina el mes en curso. Si ya había un mes adelantado, no
     *   cambia: el nuevo se suma detrás.
     * - Los créditos no cambian todavía: se reinician cuando empieza el mes nuevo (ver
     *   startPrepaidCycles()).
     * - El cliente queda con fecha_vencimiento recalculada (evento saved).
     * - Si la membresía ya terminó su ciclo, está vencida o congelada, lanza la excepción y no guarda nada.
     *
     * @throws InvalidArgumentException Si la membresía no está en curso.
     */
    public function prepayNextCycle(): void
    {
        // Solo se adelanta un mes sobre una membresía en curso; si terminó, corresponde renewCycle().
        if (! $this->estado->acceptsPayments() || $this->hasCompletedCycle()) {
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
     * - Devuelve null si no hay un mes adelantado, si el plan es libre (999 créditos o más) o si está
     *   congelada: esa fecha se va a correr al reanudarla.
     * - No modifica nada.
     *
     * @return string|null Aviso, o null si no corresponde.
     */
    public function creditsResetNotice(): ?string
    {
        // Sin mes adelantado, con pase libre o congelada, no hay una fecha que avisar.
        if (! $this->hasPrepaidCycle() || $this->estado === MembershipStatusEnum::Congelada || $this->plan->creditos_otorgados >= 999) {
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
     * - Una congelada no inicia nada: su mes en curso está parado (ver freeze()).
     * - Si no corresponde iniciar nada, no guarda y devuelve false. Correrlo otra vez no cambia nada más.
     *
     * @return bool true si inició un mes.
     */
    public function startPrepaidCycles(): bool
    {
        // Congelada: el mes en curso no corre, así que no terminó.
        if ($this->estado === MembershipStatusEnum::Congelada) {
            // No inicia nada.
            return false;
        }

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
     * - Devuelve false si la membresía ya terminó su ciclo, está vencida o congelada: no hay mes que adelantar.
     * - Devuelve true si ya tiene algún pago (el mes en curso está pago) o si vence dentro de los
     *   próximos 7 días (por ejemplo, un socio importado, que no tiene pagos cargados).
     * - Devuelve false en otro caso: es una membresía recién creada que todavía no se cobró.
     * - No modifica nada.
     *
     * @return bool true si conviene sugerir "Próximo mes".
     */
    public function suggestsPrepayment(): bool
    {
        // Terminada, cerrada o congelada: el pago no es un adelanto.
        if (! $this->estado->acceptsPayments() || $this->hasCompletedCycle()) {
            // No aplica.
            return false;
        }

        // Está por vencer, o el mes en curso ya se cobró.
        return $this->fecha_vencimiento->lessThanOrEqualTo(today()->addDays(7)) || $this->payments()->active()->exists();
    }

    /**
     * Da cortesía: habilita la membresía por confianza del dueño (Activo flex), sin fecha de fin.
     *
     * Precondiciones:
     * - La membresía existe en la base y no está vencida ni congelada.
     *
     * Postcondiciones:
     * - estado = ActivoFlex: el socio puede escanear y entrar aunque su fecha haya terminado.
     * - No cambia fecha_vencimiento ni los créditos.
     * - El cliente de la membresía queda en estado Activo temporal.
     * - La cortesía no termina sola (el cierre de ciclo de la madrugada no toca Activo flex):
     *   termina cuando el socio renueva (ver renewCycle()) o cuando el dueño le cambia el estado.
     * - Los cambios de la membresía y del cliente se guardan juntos (si uno falla, no queda ninguno)
     *   y quedan también en esta instancia.
     * - Si la membresía está vencida o congelada, lanza la excepción y no guarda nada.
     *
     * @throws InvalidArgumentException Si la membresía está vencida o congelada.
     */
    public function grantCourtesy(): void
    {
        // Una membresía cerrada no se reabre con cortesía: se le crea una nueva al cliente.
        if ($this->estado === MembershipStatusEnum::Vencida) {
            // Corta sin guardar nada.
            throw new InvalidArgumentException('La membresía está vencida; creale una nueva.');
        }

        // Congelada: primero se reanuda, para no perder el registro ni los días.
        if ($this->estado === MembershipStatusEnum::Congelada) {
            // Corta sin guardar nada.
            throw new InvalidArgumentException('La membresía está congelada: primero reanudala.');
        }

        // Guarda membresía y cliente en una transacción: o cambian los dos o ninguno.
        DB::transaction(function (): void {
            // Habilitada por cortesía del dueño.
            $this->update(['estado' => MembershipStatusEnum::ActivoFlex]);

            // El cliente pasa a Activo temporal: puede entrar aunque todavía no renovó.
            $this->client->update(['estado' => ClientStatusEnum::ActivoTemporal]);
        });
    }

    /**
     * Filtra las membresías con un saldo por cobrar.
     *
     * Precondiciones:
     * - Ninguna.
     *
     * Postcondiciones:
     * - La consulta queda limitada a las membresías no vencidas con saldo_pendiente mayor a 0. Es la
     *   misma regla de owesBalance(): cerrar una membresía (Vencida) da su saldo por perdido.
     * - No ejecuta la consulta ni modifica datos.
     *
     * @param  Builder<Membership>  $query  Consulta de membresías.
     */
    #[Scope]
    protected function owingBalance(Builder $query): void
    {
        // Las cerradas no admiten pagos: su saldo ya no se reclama.
        $query->where('estado', '!=', MembershipStatusEnum::Vencida)
            // Y falta pagar algo.
            ->where('saldo_pendiente', '>', 0);
    }

    /**
     * Indica si falta pagar una parte de la cuota.
     *
     * Precondiciones:
     * - Ninguna.
     *
     * Postcondiciones:
     * - Devuelve true si no está vencida y saldo_pendiente es mayor a 0.
     * - No modifica datos.
     */
    public function owesBalance(): bool
    {
        // Abierta y con algo por pagar.
        return $this->estado !== MembershipStatusEnum::Vencida && (float) $this->saldo_pendiente > 0;
    }

    /**
     * Filtra las membresías a las que se les puede cobrar algo: una cuota o un saldo.
     *
     * Precondiciones:
     * - Ninguna.
     *
     * Postcondiciones:
     * - La consulta queda limitada a las que admiten pagos (ver acceptingPayments()) y a las
     *   congeladas con saldo_pendiente mayor a 0. Es la misma regla de canBeCharged().
     * - No ejecuta la consulta ni modifica datos.
     *
     * @param  Builder<Membership>  $query  Consulta de membresías.
     */
    #[Scope]
    protected function chargeable(Builder $query): void
    {
        // Agrupa las dos condiciones para no romper otros filtros de la consulta.
        $query->where(fn (Builder $query): Builder => $query
            // Se le puede cobrar una cuota.
            ->whereIn('estado', MembershipStatusEnum::payableCases())
            // O está congelada y quedó debiendo una parte.
            ->orWhere(fn (Builder $query): Builder => $query
                ->where('estado', MembershipStatusEnum::Congelada)
                ->where('saldo_pendiente', '>', 0)));
    }

    /**
     * Indica si se le puede cobrar algo: una cuota o, si está congelada, solo el saldo que debe.
     *
     * Precondiciones:
     * - Ninguna.
     *
     * Postcondiciones:
     * - true si su estado admite pagos, o si está congelada y debe un saldo. No modifica datos.
     *
     * @return bool true si corresponde ofrecer el cobro.
     */
    public function canBeCharged(): bool
    {
        // El saldo no renueva ni cambia fechas, así que se puede pagar aunque esté congelada.
        return $this->estado->acceptsPayments()
            || ($this->estado === MembershipStatusEnum::Congelada && $this->owesBalance());
    }

    /**
     * Indica si un pago de cuota paga un mes que todavía no se empezó a cobrar.
     *
     * Solo en ese caso pagar menos que el precio del plan puede dejar un saldo: si el mes ya tenía
     * pagos, lo que faltaba quedó anotado (o se decidió que era un descuento) en el primero.
     *
     * Precondiciones:
     * - La membresía existe en la base. Se consulta antes de guardar el pago.
     *
     * Postcondiciones:
     * - Devuelve true si el pago renueva (ciclo terminado), si adelanta el mes siguiente o si es el
     *   primer pago vigente de la membresía.
     * - No modifica datos.
     *
     * @param  bool  $adelantaMes  true si paga el mes siguiente de una membresía en curso.
     */
    public function startsUnpaidMonth(bool $adelantaMes): bool
    {
        // Mes nuevo, mes adelantado o primer pago.
        return $adelantaMes || $this->hasCompletedCycle() || ! $this->payments()->active()->exists();
    }

    /**
     * Anota lo que el socio queda debiendo de un mes que pagó en partes.
     *
     * La llama Client::registerPayment() con la diferencia entre el precio del plan y lo que pagó.
     *
     * Precondiciones:
     * - $monto es un número mayor a 0 con hasta 2 decimales.
     *
     * Postcondiciones:
     * - saldo_pendiente aumenta en $monto: si ya debía algo de un mes anterior, se suma.
     * - saldo_vence queda en $vence, la última fecha acordada.
     * - No cambia el estado, las fechas de la membresía ni los créditos.
     * - Si el monto no es positivo, lanza la excepción y no guarda nada.
     *
     * @param  string  $monto  Lo que falta pagar.
     * @param  CarbonInterface  $vence  Fecha en la que quedó en pagarlo.
     *
     * @throws InvalidArgumentException Si el monto no es positivo.
     */
    public function addBalance(string $monto, CarbonInterface $vence): void
    {
        // Lo que falta, en centavos para sumar sin errores de redondeo.
        $cents = SaleQuote::toCents($monto);

        // Sin nada que deber no hay saldo que anotar.
        if ($cents <= 0) {
            // Corta sin guardar nada.
            throw new InvalidArgumentException('El saldo debe ser mayor a cero.');
        }

        // Suma el saldo y guarda la fecha acordada.
        $this->update([
            // Lo que ya debía más lo nuevo.
            'saldo_pendiente' => SaleQuote::toAmount(SaleQuote::toCents($this->saldo_pendiente) + $cents),
            // Cuándo quedó en pagarlo.
            'saldo_vence' => $vence->toDateString(),
        ]);
    }

    /**
     * Descuenta del saldo lo que el socio acaba de pagar.
     *
     * La llama Client::registerBalancePayment().
     *
     * Precondiciones:
     * - $monto es un número mayor a 0 y no supera saldo_pendiente.
     *
     * Postcondiciones:
     * - saldo_pendiente baja en $monto.
     * - Si queda en 0, saldo_vence = null (ver booted()). Si todavía debe, saldo_vence queda en
     *   $vence o, si es null, en la fecha que ya tenía.
     * - No cambia el estado, las fechas de la membresía ni los créditos: pagar un saldo no renueva.
     * - Si el monto no es positivo o supera el saldo, lanza la excepción y no guarda nada.
     *
     * @param  string  $monto  Lo que pagó.
     * @param  CarbonInterface|null  $vence  Nueva fecha para lo que siga faltando.
     *
     * @throws InvalidArgumentException Si el monto no es positivo o supera el saldo.
     */
    public function settleBalance(string $monto, ?CarbonInterface $vence = null): void
    {
        // Lo que pagó y lo que debía, en centavos.
        $cents = SaleQuote::toCents($monto);
        $owed = SaleQuote::toCents($this->saldo_pendiente);

        // Pagar de más suele ser un error de tipeo, o un pago que incluye otro mes.
        if ($cents <= 0 || $cents > $owed) {
            // Corta sin guardar nada.
            throw new InvalidArgumentException('El monto tiene que ser mayor a cero y no superar el saldo pendiente.');
        }

        // Baja el saldo.
        $this->update([
            // Lo que sigue faltando.
            'saldo_pendiente' => SaleQuote::toAmount($owed - $cents),
            // Fecha nueva, si se acordó otra.
            'saldo_vence' => $vence?->toDateString() ?? $this->saldo_vence?->toDateString(),
        ]);
    }

    /**
     * Foto de lo que un cobro puede cambiar en la membresía y en el cliente.
     *
     * Se guarda en cada pago, antes y después, para poder deshacerlo si se anula (ver
     * PaymentCorrectionService).
     *
     * Precondiciones:
     * - La membresía existe en la base.
     *
     * Postcondiciones:
     * - Devuelve los valores que están guardados en la base, no los que tenga esta instancia, en
     *   tipos que se guardan igual en JSON (textos, enteros o null).
     * - No modifica datos.
     *
     * @return array{fecha_inicio: string, fecha_vencimiento: string, fin_ciclo_actual: string|null, estado: string, creditos_disponibles: int, saldo_pendiente: string, saldo_vence: string|null, cliente_estado: string}
     */
    public function paymentSnapshot(): array
    {
        // Relee la membresía y su cliente (aunque esté dado de baja).
        $current = static::query()->with('client')->findOrFail($this->getKey());

        // Devuelve los datos con el nombre de su columna.
        return [
            // Período.
            'fecha_inicio' => $current->fecha_inicio->toDateString(),
            'fecha_vencimiento' => $current->fecha_vencimiento->toDateString(),
            'fin_ciclo_actual' => $current->fin_ciclo_actual?->toDateString(),
            // Acceso y créditos.
            'estado' => $current->estado->value,
            'creditos_disponibles' => $current->creditos_disponibles,
            // Lo que debe.
            'saldo_pendiente' => $current->saldo_pendiente,
            'saldo_vence' => $current->saldo_vence?->toDateString(),
            // Estado del cliente.
            'cliente_estado' => $current->client->estado->value,
        ];
    }

    /**
     * Congela la membresía desde hoy (vacaciones, lesión): deja de correr sin perder días ni clases.
     *
     * Precondiciones:
     * - La membresía está Entrenando, ya empezó y no venció (el día del vencimiento inclusive).
     * - $vuelta, el día en que vuelve a entrar, es posterior a hoy y no pasa de
     *   config('gym.freeze_max_days') días.
     *
     * Postcondiciones:
     * - Se creó y devolvió un MembershipFreeze abierto, desde hoy, con la vuelta prevista, el
     *   motivo y quién la congeló.
     * - estado = Congelada: no permite entrar ni admite pagos de cuota (sí del saldo que ya debía).
     *   El vencimiento, el fin del mes en curso y los créditos no
     *   cambian: el vencimiento se corre recién al reanudar (ver unfreeze()).
     * - El cliente queda Congelado, salvo que tenga otra membresía que lo deje entrar.
     * - Todo se guarda junto: si algo falla, no queda nada. La fila se bloquea, así dos personas a
     *   la vez no la congelan dos veces.
     * - Si alguna precondición no se cumple, lanza la excepción y no guarda nada.
     *
     * @param  CarbonInterface  $vuelta  Día previsto de vuelta (ese día ya entra).
     * @param  string|null  $motivo  Por qué se congela (opcional).
     * @param  User  $congeladaPor  Quién la congela.
     * @return MembershipFreeze El congelamiento abierto.
     *
     * @throws InvalidArgumentException Si no se puede congelar o la fecha de vuelta no es válida.
     */
    public function freeze(CarbonInterface $vuelta, ?string $motivo, User $congeladaPor): MembershipFreeze
    {
        return DB::transaction(function () use ($vuelta, $motivo, $congeladaPor): MembershipFreeze {
            // Relee la fila y la bloquea hasta terminar.
            $this->lockAndReload();

            // Solo una membresía vigente tiene días para guardar.
            if (! $this->canBeFrozen()) {
                // Corta sin guardar nada.
                throw new InvalidArgumentException('Solo se puede congelar una membresía Entrenando que ya empezó y no venció.');
            }

            // Días que va a estar congelada, sin contar la hora.
            $days = (int) today()->diffInDays($vuelta->copy()->startOfDay(), absolute: false);
            // Tope configurable.
            $max = self::maxFreezeDays();

            // Al menos un día, y sin pasarse del tope.
            if ($days < 1 || $days > $max) {
                // Corta sin guardar nada.
                throw new InvalidArgumentException("La vuelta tiene que ser entre mañana y dentro de {$max} días.");
            }

            // Registra el congelamiento.
            $freeze = $this->freezes()->create([
                // Desde hoy.
                'desde' => today()->toDateString(),
                // Cuándo vuelve.
                'hasta_previsto' => $vuelta->toDateString(),
                // Por qué, si lo anotaron.
                'motivo' => filled($motivo) ? trim($motivo) : null,
                // Quién.
                'congelada_por_user_id' => $congeladaPor->id,
            ]);

            // Deja de permitir la entrada y los pagos.
            $this->update(['estado' => MembershipStatusEnum::Congelada]);

            // El cliente queda Congelado, si no puede entrar con otra membresía.
            if (! $this->client->hasGymAccess()) {
                $this->client->update(['estado' => ClientStatusEnum::Congelado]);
            }

            return $freeze;
        });
    }

    /**
     * Reanuda una membresía congelada y le corre el vencimiento los días que estuvo parada.
     *
     * La llaman el botón Reanudar (antes de la fecha prevista), el comando
     * memberships:resume-frozen (en la fecha prevista) y el ingreso con QR, si ese comando no corrió.
     *
     * Precondiciones:
     * - La membresía está Congelada.
     *
     * Postcondiciones:
     * - El congelamiento queda cerrado hoy o, si la fecha prevista ya pasó, en esa fecha: los días
     *   de más no se regalan, porque desde ese día ya podía entrar.
     * - fecha_vencimiento se corre los días que realmente estuvo congelada (0 si se reanuda el
     *   mismo día). Los créditos no cambian.
     * - Si tenía un mes pagado por adelantado, fin_ciclo_actual se corre los mismos días: conserva
     *   lo que le quedaba del mes en curso y el siguiente arranca más tarde.
     * - estado = Entrenando. El cliente que estaba Congelado o En pausa pasa a Entrenando.
     * - Todo se guarda junto, con la fila bloqueada: reanudarla dos veces a la vez no suma días de más.
     * - Si no está congelada, lanza la excepción y no guarda nada.
     *
     * @param  User|null  $reanudadaPor  Quién la reanuda (null: volvió sola).
     * @return MembershipFreeze El congelamiento cerrado.
     *
     * @throws InvalidArgumentException Si la membresía no está congelada.
     */
    public function unfreeze(?User $reanudadaPor = null): MembershipFreeze
    {
        return DB::transaction(function () use ($reanudadaPor): MembershipFreeze {
            // Relee la fila y la bloquea hasta terminar.
            $this->lockAndReload();
            // Congelamiento abierto, leído de la base.
            $freeze = $this->activeFreeze()->first();

            // Puede haberla reanudado otra persona recién.
            if ($this->estado !== MembershipStatusEnum::Congelada || $freeze === null) {
                // Corta sin guardar nada.
                throw new InvalidArgumentException('La membresía no está congelada.');
            }

            // Vuelve hoy, o el día previsto si ya pasó.
            $freeze->update([
                'reanudada_el' => $freeze->hasta_previsto->min(Carbon::today())->toDateString(),
                'reanudada_por_user_id' => $reanudadaPor?->id,
            ]);

            // Corre el vencimiento y vuelve a permitir la entrada.
            $this->update([
                // Los días que estuvo parada.
                'fecha_vencimiento' => $this->fecha_vencimiento->copy()->addDays($freeze->days())->toDateString(),
                // Con un mes adelantado, el mes en curso también termina más tarde (null si no hay).
                'fin_ciclo_actual' => $this->fin_ciclo_actual?->copy()->addDays($freeze->days())->toDateString(),
                // Vuelve al estado normal.
                'estado' => MembershipStatusEnum::Entrenando,
            ]);

            // El cliente vuelve a entrenar; si alguien lo pasó a mano a otro estado, se respeta.
            if (in_array($this->client->estado, [ClientStatusEnum::Congelado, ClientStatusEnum::EnPausa], true)) {
                $this->client->update(['estado' => ClientStatusEnum::Entrenando]);
            }

            return $freeze;
        });
    }

    /**
     * Indica si la membresía se puede congelar hoy.
     *
     * Postcondiciones:
     * - true si está Entrenando, ya empezó y no venció (el día del vencimiento inclusive).
     * - No modifica nada.
     *
     * @return bool true si freeze() la aceptaría.
     */
    public function canBeFrozen(): bool
    {
        // Vigente hoy: si todavía no empezó, correr el vencimiento le regalaría días.
        return $this->estado === MembershipStatusEnum::Entrenando
            && ! $this->fecha_inicio->isAfter(today())
            && ! $this->fecha_vencimiento->isBefore(today());
    }

    /**
     * Cuántos días se puede congelar por vez.
     *
     * Postcondiciones:
     * - Devuelve config('gym.freeze_max_days') (GYM_FREEZE_MAX_DAYS), al menos 1. No modifica nada.
     *
     * @return int Tope de días.
     */
    public static function maxFreezeDays(): int
    {
        // Un valor vacío o negativo no puede dejar el tope en cero.
        return max(1, (int) config('gym.freeze_max_days'));
    }

    /**
     * Bloquea la fila hasta el final de la transacción y carga en esta instancia lo que dice la base.
     *
     * Precondiciones:
     * - Se llama dentro de una transacción.
     *
     * Postcondiciones:
     * - Los atributos quedan como están en la base ahora, y las relaciones cargadas se descartan.
     */
    private function lockAndReload(): void
    {
        // Lectura con bloqueo: otra persona que quiera cambiarla espera a que termine esta.
        $fresh = self::query()->lockForUpdate()->findOrFail($this->getKey());
        // Copia lo leído y olvida el cliente, el plan y los congelamientos que estuvieran en memoria.
        $this->setRawAttributes($fresh->getAttributes(), sync: true);
        $this->unsetRelations();
    }
}
