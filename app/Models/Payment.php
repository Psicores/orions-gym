<?php

namespace App\Models;

use App\Enums\PaymentConceptEnum;
use App\Enums\PaymentMethodEnum;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Pago: plata que entregó un cliente para una de sus membresías.
 *
 * Guarda cuánto pagó, cómo, cuándo y qué usuario del staff lo cobró
 * (registrado_por_user_id), para poder rendir cuentas de la caja. concepto dice si pagó un mes
 * (cuota) o lo que había quedado debiendo de uno ya empezado (saldo).
 *
 * Un pago nunca se edita ni se borra: si está mal, se anula o se corrige (ver
 * PaymentCorrectionService). Para eso guarda cómo estaba la membresía antes y después del cobro.
 * Todo lo que sume o mire pagos tiene que usar active(), que deja afuera los anulados.
 */
#[Fillable([
    'client_id',
    'membership_id',
    'monto',
    'monto_esperado',
    'concepto',
    'metodo_pago',
    'fecha_pago',
    'registrado_por_user_id',
    'membresia_antes',
    'membresia_despues',
    'anulado_at',
    'anulado_por_user_id',
    'motivo_anulacion',
    'corrige_payment_id',
])]
class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use HasFactory;

    /**
     * Define cómo se convierten las columnas al leerlas y escribirlas desde el modelo.
     *
     * Precondiciones:
     * - monto guarda un decimal con 2 decimales.
     * - concepto guarda uno de los valores de PaymentConceptEnum (cuota, saldo).
     * - metodo_pago guarda uno de los valores de PaymentMethodEnum (efectivo, transferencia).
     * - fecha_pago guarda fecha y hora.
     *
     * Postcondiciones:
     * - monto se lee como texto con 2 decimales (por ejemplo "25000.50"), sin errores de redondeo.
     * - $payment->metodo_pago devuelve un caso de PaymentMethodEnum, y al asignarle un caso
     *   se guarda su valor de texto.
     * - $payment->concepto devuelve un caso de PaymentConceptEnum.
     * - fecha_pago se lee como objeto Carbon.
     * - Si la base tiene un medio que no existe en el enum, leerlo lanza un ValueError.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        // Devuelve el mapa "columna => tipo" que Eloquent aplica automáticamente.
        return [
            // Monto como decimal exacto de 2 posiciones (plata: nunca float).
            'monto' => 'decimal:2',
            // Qué paga (cuota o saldo) como el enum PaymentConceptEnum.
            'concepto' => PaymentConceptEnum::class,
            // Medio de pago como el enum PaymentMethodEnum en lugar de texto suelto.
            'metodo_pago' => PaymentMethodEnum::class,
            // Fecha y hora del cobro (Carbon).
            'fecha_pago' => 'datetime',
            // Precio del mes al cobrar (null si el pago no abrió un mes).
            'monto_esperado' => 'decimal:2',
            // Membresía y cliente antes y después del cobro (ver Membership::paymentSnapshot()).
            'membresia_antes' => 'array',
            'membresia_despues' => 'array',
            // Cuándo se anuló (null si está vigente).
            'anulado_at' => 'datetime',
        ];
    }

    /**
     * Cliente que hizo el pago.
     *
     * Precondiciones:
     * - client_id apunta a un cliente existente (la clave foránea lo garantiza).
     *
     * Postcondiciones:
     * - Devuelve la relación "el pago pertenece a un cliente", sin ejecutar la consulta.
     * - Incluye clientes dados de baja: el historial de caja no pierde a quién se le cobró.
     * - No modifica datos.
     *
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        // Une payments.client_id con clients.id.
        return $this->belongsTo(Client::class)
            // Incluye clientes dados de baja para no perder el historial.
            ->withTrashed();
    }

    /**
     * Membresía a la que se imputó el pago.
     *
     * Precondiciones:
     * - membership_id apunta a una membresía existente (la clave foránea lo garantiza).
     *
     * Postcondiciones:
     * - Devuelve la relación "el pago pertenece a una membresía", sin ejecutar la consulta.
     * - No modifica datos.
     *
     * @return BelongsTo<Membership, $this>
     */
    public function membership(): BelongsTo
    {
        // Une payments.membership_id con memberships.id.
        return $this->belongsTo(Membership::class);
    }

    /**
     * Usuario del staff (dueño o profe) que cobró y registró el pago.
     *
     * Precondiciones:
     * - registrado_por_user_id apunta a un usuario existente (la clave foránea lo garantiza).
     *
     * Postcondiciones:
     * - Devuelve la relación "el pago fue registrado por un usuario", sin ejecutar la consulta.
     * - $payment->registradoPor devuelve el User que lo cobró, aunque después lo hayan dado de baja.
     * - No modifica datos.
     *
     * @return BelongsTo<User, $this>
     */
    public function registradoPor(): BelongsTo
    {
        // Une payments.registrado_por_user_id con users.id (la columna no sigue la convención, por eso
        // se indica); incluye las cuentas dadas de baja para no perder quién cobró.
        return $this->belongsTo(User::class, 'registrado_por_user_id')->withTrashed();
    }

    /**
     * Deja solo los pagos vigentes.
     *
     * Precondiciones:
     * - Ninguna.
     *
     * Postcondiciones:
     * - La consulta queda limitada a los pagos sin anular. No la ejecuta ni modifica datos.
     *
     * @param  Builder<Payment>  $query  Consulta de pagos.
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        // Con el nombre de la tabla, para usarlo dentro de otras consultas.
        $query->whereNull('payments.anulado_at');
    }

    /**
     * Indica si el pago está anulado.
     *
     * Postcondiciones:
     * - Devuelve true si tiene fecha de anulación. No modifica datos.
     */
    public function isVoided(): bool
    {
        // Vigente mientras no tenga fecha de anulación.
        return $this->anulado_at !== null;
    }

    /**
     * Administrador que anuló o corrigió el pago (aunque después lo hayan dado de baja).
     *
     * @return BelongsTo<User, $this>
     */
    public function anuladoPor(): BelongsTo
    {
        // Columna anulado_por_user_id, con las cuentas dadas de baja.
        return $this->belongsTo(User::class, 'anulado_por_user_id')->withTrashed();
    }

    /**
     * Pago mal cargado al que reemplaza este, si es una corrección.
     *
     * @return BelongsTo<Payment, $this>
     */
    public function corrige(): BelongsTo
    {
        // Columna corrige_payment_id.
        return $this->belongsTo(self::class, 'corrige_payment_id');
    }

    /**
     * Pago que reemplazó a este, si se corrigió.
     *
     * @return HasOne<Payment, $this>
     */
    public function correccion(): HasOne
    {
        // El que lo nombra en corrige_payment_id.
        return $this->hasOne(self::class, 'corrige_payment_id');
    }
}
