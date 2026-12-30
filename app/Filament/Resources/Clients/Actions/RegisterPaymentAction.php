<?php

namespace App\Filament\Resources\Clients\Actions;

use App\Enums\MembershipStatusEnum;
use App\Enums\PaymentMethodEnum;
use App\Models\Client;
use App\Models\Membership;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Number;
use InvalidArgumentException;
use Livewire\Component;

/**
 * Acción "Registrar pago" (cobro rápido).
 *
 * Abre un modal con la membresía a la que se imputa el pago, el monto (sugiere el precio del
 * plan según el medio: el precio en efectivo si se paga en efectivo, el normal si no) y el
 * medio de pago. Si la membresía todavía no venció o quedó un saldo, también pregunta qué paga: el
 * saldo, el mes en curso, el próximo o uno nuevo. Si paga menos que lo que corresponde, pide qué
 * pasa con el resto (ver RemainderFields). Guarda el pago a nombre del usuario logueado mediante
 * Client::registerPayment() o, si es un saldo, Client::registerBalancePayment().
 *
 * Se puede montar sobre dos tipos de registro:
 * - Un Client (tabla de clientes y encabezado de la ficha): si el cliente tiene una sola
 *   membresía cobrable se muestra como resumen; si tiene varias, se elige en un selector.
 * - Una Membership (fila de la pestaña Membresías): el pago va directo a esa membresía.
 */
class RegisterPaymentAction extends Action
{
    // Opción "Mes en curso": el pago no cambia el vencimiento.
    private const string CURRENT_MONTH = 'en_curso';

    // Opción "Próximo mes": el pago suma un mes al vencimiento.
    private const string NEXT_MONTH = 'proximo';

    // Opción "Mes nuevo": la membresía terminó su mes y el pago inicia otro desde hoy.
    private const string NEW_MONTH = 'nuevo';

    // Opción "Saldo pendiente": paga lo que quedó debiendo; no renueva ni cambia fechas.
    private const string BALANCE = 'saldo';

    /**
     * Nombre interno de la acción (Filament lo usa para identificarla en la página).
     *
     * Precondiciones:
     * - Ninguna.
     *
     * Postcondiciones:
     * - Devuelve "registerPayment", así RegisterPaymentAction::make() no necesita nombre.
     *
     * @return string|null Nombre por defecto de la acción.
     */
    public static function getDefaultName(): ?string
    {
        // Nombre fijo de la acción.
        return 'registerPayment';
    }

    /**
     * Configura el botón, el modal y la lógica de guardado de la acción.
     *
     * Precondiciones:
     * - La acción se monta sobre un registro Client o Membership.
     * - Hay un usuario logueado en el panel.
     *
     * Postcondiciones:
     * - El botón queda deshabilitado (con un aviso) si no hay ninguna membresía a la que cobrarle.
     * - El modal pide la membresía solo cuando hay más de una opción; si no, la muestra como resumen.
     * - Al confirmar el modal se crea un Payment con el usuario logueado como registrado_por_user_id,
     *   el cliente pasa a Entrenando, se muestra una notificación y se avisa al resto de la página
     *   (eventos "pago-registrado" y "cliente-actualizado") para que el historial de pagos y la
     *   ficha del cliente se actualicen.
     * - Si se marcó "Saldo pendiente", el pago solo baja lo que debía: no cambia estados ni fechas.
     * - Si pagó una parte y el resto queda debiendo, la notificación dice cuánto y para cuándo.
     * - Si se marcó "Próximo mes", el vencimiento se corre un mes y la notificación dice la fecha nueva.
     * - Si el pago no se puede registrar, se muestra el motivo y no se guarda nada.
     */
    protected function setUp(): void
    {
        // Mantiene la configuración base de las acciones de Filament.
        parent::setUp();

        // Texto del botón.
        $this->label('Registrar pago')
            // Ícono de billetes.
            ->icon(Heroicon::OutlinedBanknotes)
            // Verde, para distinguirlo de editar/borrar.
            ->color('success')
            // Título del modal con el nombre del cliente.
            ->modalHeading(function (Model $record): string {
                // Cliente al que se le cobra (el registro, o el dueño de la membresía).
                $client = self::resolveClient($record);

                // Arma el título.
                return "Registrar pago de {$client->nombre} {$client->apellido}";
            })
            // Modal angosto: son tres datos.
            ->modalWidth('md')
            // Texto del botón que confirma el modal.
            ->modalSubmitActionLabel('Registrar')
            // Deshabilita el botón si no hay a qué membresía imputar el pago.
            ->disabled(fn (Model $record): bool => ! self::hasPayableMembership($record))
            // Explica por qué está deshabilitado (sin aviso cuando está habilitado).
            ->tooltip(fn (Model $record): ?string => self::hasPayableMembership($record)
                // Habilitado: sin tooltip.
                ? null
                // Deshabilitado: dice qué falta.
                : 'No hay membresías activas o en pausa para cobrar (a una congelada solo se le cobra el saldo que deba)')
            // Valores iniciales del modal: la membresía sugerida, el precio de su plan y efectivo.
            ->fillForm(fn (Model $record): array => self::getDefaultFormData($record))
            // Campos del modal.
            ->schema(function (Model $record): array {
                // Cliente al que se le cobra.
                $client = self::resolveClient($record);
                // Membresía ya decidida (fila de membresía, o la única cobrable del cliente); null si hay que elegir.
                $fixedMembership = self::resolveFixedMembership($record);

                // Devuelve los campos en orden.
                return [
                    // Primer campo: la membresía, como resumen o como selector según el caso.
                    $fixedMembership !== null
                        // Una sola opción: se muestra como dato, sin pedir un clic de más.
                        ? TextEntry::make('membership_summary')
                            // Texto del dato.
                            ->label('Membresía')
                            // Plan, vencimiento y estado de la membresía.
                            ->state(self::getMembershipLabel($fixedMembership))
                        // Varias opciones: se elige a cuál imputar el pago.
                        : Select::make('membership_id')
                            // Texto del campo.
                            ->label('Membresía')
                            // Las membresías del cliente a las que se les puede cobrar algo, la más nueva primero.
                            ->options(fn (): array => self::getPayableMembershipOptions($client))
                            // Obligatorio: todo pago se imputa a una membresía.
                            ->required()
                            // Avisa al servidor apenas cambia, para recalcular el monto sugerido.
                            ->live()
                            // Al elegir otra membresía, sugiere como monto el precio de su plan para el medio de pago elegido.
                            ->afterStateUpdated(function (?string $state, Get $get, Set $set) use ($client): void {
                                // Busca la membresía elegida entre las del cliente, con su plan.
                                $membership = $client->memberships()->with('plan')->find($state);
                                // Si existe, actualiza lo que se sugiere.
                                if ($membership !== null) {
                                    // Deja marcado lo que probablemente paga.
                                    $set('mes', self::getSuggestedMonth($membership));
                                    // Sugiere el saldo o el precio según el medio de pago; el usuario puede cambiarlo.
                                    $set('monto', self::getSuggestedAmount($membership, self::getSuggestedMonth($membership), $get('metodo_pago')));
                                }
                            }),
                    // Qué paga: solo se pregunta si la membresía todavía no venció o si debe un saldo.
                    ToggleButtons::make('mes')
                        // Texto del campo.
                        ->label('¿Qué paga?')
                        // Lo que se puede pagar según cómo está la membresía.
                        ->options(fn (Get $get): array => self::getMonthOptions($fixedMembership ?? $client->memberships()->with('plan')->find($get('membership_id'))))
                        // Botones uno al lado del otro.
                        ->inline()
                        // Obligatorio cuando se muestra.
                        ->required()
                        // Avisa al servidor apenas cambia, para actualizar la explicación y el monto.
                        ->live()
                        // Un saldo y un mes no valen lo mismo: vuelve a sugerir el monto.
                        ->afterStateUpdated(function (?string $state, Get $get, Set $set) use ($client, $fixedMembership): void {
                            // Membresía a cobrar: la ya decidida o la elegida en el selector, con su plan.
                            $membership = $fixedMembership ?? $client->memberships()->with('plan')->find($get('membership_id'));
                            // Si hay membresía, actualiza el monto.
                            if ($membership !== null) {
                                // Saldo o precio del plan; el usuario puede cambiarlo.
                                $set('monto', self::getSuggestedAmount($membership, $state, $get('metodo_pago')));
                            }
                        })
                        // Dice qué va a pasar con el vencimiento y los créditos.
                        ->helperText(fn (Get $get): ?string => self::getMonthHelp(
                            // Membresía a cobrar: la ya decidida o la elegida en el selector.
                            $fixedMembership ?? $client->memberships()->find($get('membership_id')),
                            // Opción marcada.
                            $get('mes'),
                        ))
                        // Si solo puede iniciar un mes nuevo (ciclo terminado y sin saldo) no hay nada que elegir.
                        ->visible(fn (Get $get): bool => ! in_array(
                            array_keys(self::getMonthOptions($fixedMembership ?? $client->memberships()->with('plan')->find($get('membership_id')))),
                            [[], [self::NEW_MONTH]],
                            true,
                        )),
                    // Monto cobrado.
                    TextInput::make('monto')
                        // Texto del campo.
                        ->label('Monto')
                        // Solo números.
                        ->numeric()
                        // Muestra el signo $ antes del número.
                        ->prefix('$')
                        // Permite centavos.
                        ->step(0.01)
                        // No acepta cero ni negativos.
                        ->minValue(0.01)
                        // El saldo es un tope; si no, el máximo que entra en la columna decimal(10,2).
                        ->maxValue(fn (Get $get): string => $get('mes') === self::BALANCE
                            ? (($fixedMembership ?? $client->memberships()->with('plan')->find($get('membership_id')))?->saldo_pendiente ?? '99999999.99')
                            : '99999999.99')
                        // Explica el tope cuando paga un saldo.
                        ->validationMessages(['max' => 'No puede superar el saldo pendiente. Si también paga otro mes, registralo como un pago aparte.'])
                        // Avisa al servidor al salir del campo, para ver si queda un resto.
                        ->live(onBlur: true)
                        // Obligatorio.
                        ->required(),
                    // Si paga menos: qué pasa con el resto y cuándo lo paga.
                    ...RemainderFields::make(
                        // Lo que habría que pagar para no deber nada.
                        total: fn (Get $get): ?string => self::getExpectedAmount($fixedMembership ?? $client->memberships()->with('plan')->find($get('membership_id')), $get('mes'), $get('metodo_pago')),
                        // Un saldo no se descuenta: lo que falte se sigue debiendo.
                        canDiscount: fn (Get $get): bool => $get('mes') !== self::BALANCE,
                    ),
                    // Medio de pago, como botones para elegir con un clic.
                    ToggleButtons::make('metodo_pago')
                        // Texto del campo.
                        ->label('Medio de pago')
                        // Opciones, colores e íconos tomados del enum.
                        ->options(PaymentMethodEnum::class)
                        // Botones uno al lado del otro.
                        ->inline()
                        // Obligatorio.
                        ->required()
                        // Avisa al servidor apenas cambia, para recalcular el monto sugerido.
                        ->live()
                        // Al cambiar el medio, sugiere el precio que le corresponde: en efectivo, el precio en efectivo del plan; si no, el normal.
                        ->afterStateUpdated(function (PaymentMethodEnum|string|null $state, Get $get, Set $set) use ($client, $fixedMembership): void {
                            // Membresía a cobrar: la ya decidida o la elegida en el selector, con su plan.
                            $membership = $fixedMembership ?? $client->memberships()->with('plan')->find($get('membership_id'));
                            // Si hay membresía, actualiza el monto.
                            if ($membership !== null) {
                                // Precio del plan para el medio elegido (o el saldo, que no cambia); el usuario puede cambiarlo.
                                $set('monto', self::getSuggestedAmount($membership, $get('mes'), $state));
                            }
                        }),
                ];
            })
            // Lógica al confirmar el modal.
            ->action(function (array $data, Model $record, Component $livewire): void {
                // Cliente al que se le cobra.
                $client = self::resolveClient($record);
                // Membresía: la ya decidida o, si se eligió en el selector, la elegida entre las del cliente.
                $membership = self::resolveFixedMembership($record)
                    ?? $client->memberships()->find($data['membership_id'] ?? null);
                // Usuario logueado: es quien cobró.
                $user = auth()->user();

                // Si la membresía no es del cliente o no hay usuario, no sigue.
                if (! $membership instanceof Membership || ! $user instanceof User) {
                    // Avisa el error en pantalla.
                    Notification::make()->title('No se pudo registrar el pago')->danger()->send();

                    // Sale sin guardar.
                    return;
                }

                // Qué paga (el campo no llega si no había nada que elegir).
                $month = $data['mes'] ?? null;
                // Paga el mes que viene.
                $adelantaMes = $month === self::NEXT_MONTH;
                // Medio de pago (el campo puede devolver el caso del enum o su valor).
                $paymentMethod = $data['metodo_pago'] instanceof PaymentMethodEnum ? $data['metodo_pago'] : PaymentMethodEnum::from($data['metodo_pago']);
                // Cuándo paga el resto (solo llega si pagó una parte y queda debiendo).
                $balanceDue = isset($data['saldo_vence']) ? Carbon::parse($data['saldo_vence']) : null;

                // Intenta guardar el pago; el modelo valida membresía y monto.
                try {
                    // Crea el pago a nombre del usuario logueado (monto como texto, para no perder centavos).
                    $payment = $month === self::BALANCE
                        // Paga lo que debía: no renueva.
                        ? $client->registerBalancePayment($membership, (string) $data['monto'], $paymentMethod, $user, $balanceDue)
                        // Paga un mes, entero o en partes.
                        : $client->registerPayment($membership, (string) $data['monto'], $paymentMethod, $user, $adelantaMes, $balanceDue);
                } catch (InvalidArgumentException $exception) {
                    // Muestra el motivo (membresía vencida, de otro cliente o monto inválido).
                    Notification::make()->title('No se pudo registrar el pago')->body($exception->getMessage())->danger()->send();

                    // Sale sin guardar.
                    return;
                }

                // Confirma el cobro con el monto formateado en pesos y el medio usado.
                Notification::make()
                    // Título de la notificación.
                    ->title('Pago registrado')
                    // Detalle: monto, medio de pago, el vencimiento nuevo si adelantó un mes y lo que queda debiendo.
                    ->body(Number::currency((float) $payment->monto, in: 'ARS', locale: 'es_AR').' en '.mb_strtolower($payment->metodo_pago->getLabel())
                        .($adelantaMes ? ". Ahora vence el {$membership->fecha_vencimiento->format('d/m/Y')}." : '')
                        .self::getBalanceNotice($membership, $month === self::BALANCE))
                    // Verde.
                    ->success()
                    // La muestra.
                    ->send();

                // Avisa a la página que el cliente cambió (la ficha relee su estado y su último pago).
                $livewire->dispatch('cliente-actualizado');
                // Avisa a la página para que la pestaña "Pagos" vuelva a cargar la tabla.
                $livewire->dispatch('pago-registrado');
            });
    }

    /**
     * Devuelve el cliente al que se le cobra, según sobre qué registro está montada la acción.
     *
     * Precondiciones:
     * - $record es un Client o una Membership.
     *
     * Postcondiciones:
     * - Si es un Client, devuelve ese mismo objeto (así sus cambios se ven en la página).
     * - Si es una Membership, devuelve su cliente (aunque esté dado de baja).
     * - No modifica datos.
     *
     * @throws InvalidArgumentException Si el registro no es de ninguno de los dos tipos.
     */
    private static function resolveClient(Model $record): Client
    {
        // Elige según el tipo de registro.
        return match (true) {
            // La acción está sobre el cliente.
            $record instanceof Client => $record,
            // La acción está sobre una membresía: el cliente es su dueño.
            $record instanceof Membership => $record->client,
            // Cualquier otro registro es un error de programación.
            default => throw new InvalidArgumentException('RegisterPaymentAction solo se usa sobre clientes o membresías.'),
        };
    }

    /**
     * Devuelve la membresía a la que va el pago cuando no hay nada que elegir.
     *
     * Precondiciones:
     * - $record es un Client o una Membership.
     *
     * Postcondiciones:
     * - Sobre una Membership: devuelve esa membresía.
     * - Sobre un Client con exactamente una membresía cobrable: devuelve esa (con su plan cargado).
     * - Sobre un Client con ninguna o con varias: devuelve null (no hay, o hay que elegir).
     * - No modifica datos.
     */
    private static function resolveFixedMembership(Model $record): ?Membership
    {
        // En una fila de membresía, el pago va a esa membresía.
        if ($record instanceof Membership) {
            // No hay nada que elegir.
            return $record;
        }

        // Trae como mucho dos membresías cobrables del cliente (alcanza para saber si hay una sola).
        $payable = self::resolveClient($record)->memberships()->chargeable()->with('plan')->limit(2)->get();

        // Si hay exactamente una, es esa; si no, null.
        return $payable->count() === 1 ? $payable->first() : null;
    }

    /**
     * Indica si hay alguna membresía a la que se le pueda cobrar desde este registro.
     *
     * Precondiciones:
     * - $record es un Client o una Membership.
     *
     * Postcondiciones:
     * - Sobre una Membership: true si se le puede cobrar algo (ver Membership::canBeCharged()).
     * - Sobre un Client: true si tiene al menos una membresía así.
     * - No modifica datos.
     */
    private static function hasPayableMembership(Model $record): bool
    {
        // En una fila de membresía, depende solo de su estado.
        if ($record instanceof Membership) {
            // Activa, pausada, o congelada con un saldo: se le puede cobrar.
            return $record->canBeCharged();
        }

        // En un cliente, alcanza con que exista una membresía cobrable.
        return self::resolveClient($record)->memberships()->chargeable()->exists();
    }

    /**
     * Arma los valores con los que se abre el modal.
     *
     * Precondiciones:
     * - $record es un Client o una Membership.
     *
     * Postcondiciones:
     * - membership_id es la membresía ya decidida o, si hay varias, la cobrable con fecha de
     *   inicio más reciente (null si no hay ninguna).
     * - monto es el saldo pendiente si lo hay; si no, el precio en efectivo del plan de esa
     *   membresía, o el normal si el plan no tiene precio en efectivo (null si no hay membresía).
     * - mes es lo que probablemente paga (ver getSuggestedMonth()).
     * - Si después se escribe un monto menor, el resto queda debiendo y se propone pagarlo en una semana.
     * - metodo_pago es efectivo.
     * - No modifica datos.
     *
     * @return array{membership_id: int|null, mes: string, monto: string|null, metodo_pago: string, resto: string, saldo_vence: string}
     */
    private static function getDefaultFormData(Model $record): array
    {
        // Usa la membresía ya decidida o, si hay que elegir, sugiere la cobrable más reciente del cliente.
        $membership = self::resolveFixedMembership($record)
            ?? self::resolveClient($record)->memberships()->chargeable()->with('plan')->latest('fecha_inicio')->latest('id')->first();

        // Devuelve los valores iniciales de cada campo.
        return [
            // Membresía sugerida.
            'membership_id' => $membership?->id,
            // Lo que probablemente paga.
            'mes' => self::getSuggestedMonth($membership),
            // Saldo, o precio del plan en efectivo (el medio que viene elegido), como monto sugerido.
            'monto' => $membership === null ? null : self::getSuggestedAmount($membership, self::getSuggestedMonth($membership), PaymentMethodEnum::Efectivo),
            // Efectivo, el medio más común en el mostrador.
            'metodo_pago' => PaymentMethodEnum::Efectivo->value,
            // Si paga menos, lo que falta queda como saldo.
            'resto' => RemainderFields::OWES,
            // Fecha propuesta para pagarlo.
            'saldo_vence' => RemainderFields::defaultDueDate(),
        ];
    }

    /**
     * Indica si la membresía está en curso: abierta y con su mes sin terminar.
     *
     * Precondiciones:
     * - $membership puede ser null (todavía no se eligió ninguna).
     *
     * Postcondiciones:
     * - Devuelve true solo si admite pagos y no terminó su ciclo (ver Membership::hasCompletedCycle()).
     * - No modifica datos.
     */
    private static function isRunning(?Membership $membership): bool
    {
        // Existe, se le puede cobrar y su mes no terminó.
        return $membership !== null && $membership->estado->acceptsPayments() && ! $membership->hasCompletedCycle();
    }

    /**
     * Opción que se deja marcada en "¿Qué paga?".
     *
     * Precondiciones:
     * - $membership puede ser null (todavía no se eligió ninguna).
     *
     * Postcondiciones:
     * - Si debe un saldo, BALANCE. Si terminó su mes, NEW_MONTH. Si está en curso, NEXT_MONTH cuando
     *   lo más probable es un adelanto (ver Membership::suggestsPrepayment()) y si no CURRENT_MONTH.
     * - No modifica datos.
     */
    private static function getSuggestedMonth(?Membership $membership): string
    {
        // Elige según cómo está la membresía.
        return match (true) {
            // Primero, lo que ya debe.
            $membership?->owesBalance() => self::BALANCE,
            // Terminó su mes: el pago inicia otro.
            $membership !== null && ! self::isRunning($membership) => self::NEW_MONTH,
            // Está por vencer, o el mes ya se cobró.
            $membership?->suggestsPrepayment() => self::NEXT_MONTH,
            // Primer pago de una membresía nueva.
            default => self::CURRENT_MONTH,
        };
    }

    /**
     * Lo que se puede pagar de una membresía, para elegir en "¿Qué paga?".
     *
     * Precondiciones:
     * - $membership puede ser null (todavía no se eligió ninguna).
     *
     * Postcondiciones:
     * - Con saldo: "Saldo pendiente" y, según si está en curso o no, "Próximo mes" o "Mes nuevo".
     * - Sin saldo y en curso: "Mes en curso" y "Próximo mes".
     * - Sin saldo y con el mes terminado: solo "Mes nuevo".
     * - Congelada: solo "Saldo pendiente", si debe algo.
     * - Sin membresía devuelve un array vacío. No modifica datos.
     *
     * @return array<string, string>
     */
    private static function getMonthOptions(?Membership $membership): array
    {
        // Sin membresía no hay nada que pagar.
        if ($membership === null) {
            // Ninguna opción.
            return [];
        }

        // Congelada: no se le cobra ningún mes hasta reanudarla.
        if ($membership->estado === MembershipStatusEnum::Congelada) {
            // Solo lo que ya debía.
            return $membership->owesBalance() ? [self::BALANCE => 'Saldo pendiente'] : [];
        }

        // Si el mes no terminó.
        $running = self::isRunning($membership);

        // Arma las opciones en orden y saca las que no corresponden.
        return array_filter([
            // Lo que quedó debiendo.
            self::BALANCE => $membership->owesBalance() ? 'Saldo pendiente' : null,
            // Con un saldo anotado, lo que falta del mes en curso es ese saldo.
            self::CURRENT_MONTH => $running && ! $membership->owesBalance() ? 'Mes en curso' : null,
            // Adelanto.
            self::NEXT_MONTH => $running ? 'Próximo mes' : null,
            // Renovación.
            self::NEW_MONTH => $running ? null : 'Mes nuevo',
        ]);
    }

    /**
     * Monto que se sugiere según lo que paga y el medio de pago.
     *
     * Postcondiciones:
     * - "Saldo pendiente": lo que debe, sin importar el medio.
     * - El resto: el precio del plan para ese medio (ver Plan::priceFor()).
     * - No modifica datos.
     */
    private static function getSuggestedAmount(Membership $membership, ?string $month, PaymentMethodEnum|string|null $method): string
    {
        // El saldo ya está fijado; un mes vale lo que dice el plan.
        return $month === self::BALANCE ? $membership->saldo_pendiente : $membership->plan->priceFor($method);
    }

    /**
     * Cuánto habría que pagar para no quedar debiendo nada.
     *
     * Precondiciones:
     * - $membership puede ser null (todavía no se eligió ninguna).
     *
     * Postcondiciones:
     * - Devuelve el monto sugerido si el pago cancela un saldo o abre un mes (ver
     *   Membership::startsUnpaidMonth()).
     * - Devuelve null si el mes en curso ya tenía pagos y no quedó saldo: no se sabe cuánto falta, así
     *   que no se pregunta por el resto.
     * - No modifica datos.
     */
    private static function getExpectedAmount(?Membership $membership, ?string $month, PaymentMethodEnum|string|null $method): ?string
    {
        // Sin membresía no hay monto esperado.
        if ($membership === null) {
            // No se pregunta por el resto.
            return null;
        }

        // Un saldo, o un mes que todavía no se empezó a cobrar.
        return $month === self::BALANCE || $membership->startsUnpaidMonth($month === self::NEXT_MONTH)
            // Lo que corresponde pagar.
            ? self::getSuggestedAmount($membership, $month, $method)
            // Mes ya cobrado: no aplica.
            : null;
    }

    /**
     * Frase de la notificación sobre lo que queda debiendo.
     *
     * Postcondiciones:
     * - Si debe algo: cuánto y para cuándo. Si acaba de pagar todo el saldo: que no debe nada. Si no,
     *   texto vacío. No modifica datos.
     */
    private static function getBalanceNotice(Membership $membership, bool $paidBalance): string
    {
        // No debe nada.
        if (! $membership->owesBalance()) {
            // Solo se aclara si venía debiendo.
            return $paidBalance ? '. Ya no debe nada.' : '';
        }

        // Monto en pesos.
        $amount = Number::currency((float) $membership->saldo_pendiente, in: 'ARS', locale: 'es_AR');

        // Cuánto y para cuándo.
        return ". Queda debiendo {$amount}, para el {$membership->saldo_vence?->format('d/m/Y')}.";
    }

    /**
     * Explica qué hace el pago según el mes marcado.
     *
     * Precondiciones:
     * - $membership puede ser null (todavía no se eligió ninguna).
     *
     * Postcondiciones:
     * - "Saldo pendiente": dice que no cambia el vencimiento y, si el mes terminó, que no lo renueva;
     *   si está congelada, que sigue congelada.
     * - "Mes nuevo": dice el vencimiento nuevo.
     * - "Próximo mes": dice el vencimiento nuevo y que los créditos se reinician al empezar ese mes.
     * - "Mes en curso": dice que el vencimiento no cambia.
     * - Sin membresía devuelve null.
     * - No modifica datos.
     */
    private static function getMonthHelp(?Membership $membership, ?string $month): ?string
    {
        // Sin membresía no hay fecha que mostrar.
        if ($membership === null) {
            // No muestra texto.
            return null;
        }

        // Saldo de una congelada: pagarlo no la reanuda.
        if ($month === self::BALANCE && $membership->estado === MembershipStatusEnum::Congelada) {
            // Aclara que sigue igual.
            return 'Paga lo que debía. La membresía sigue congelada.';
        }

        // Saldo de un mes terminado: pagarlo no lo habilita a entrar.
        if ($month === self::BALANCE && ! self::isRunning($membership)) {
            // Aclara que falta renovar.
            return 'Paga lo que debía. No renueva: para seguir entrenando tiene que pagar también el mes nuevo.';
        }

        // Mes nuevo: el mismo cálculo que hace Membership::renewCycle().
        if ($month === self::NEW_MONTH) {
            // Muestra el vencimiento nuevo.
            return 'Arranca hoy y vence el '.today()->addMonthNoOverflow()->format('d/m/Y').'.';
        }

        // Saldo o mes en curso: no se mueve nada.
        if ($month !== self::NEXT_MONTH) {
            // Muestra el vencimiento actual.
            return "Sigue venciendo el {$membership->fecha_vencimiento->format('d/m/Y')}.";
        }

        // Próximo mes: el mismo cálculo que hace Membership::prepayNextCycle().
        return "Pasa a vencer el {$membership->fecha_vencimiento->copy()->addMonthNoOverflow()->format('d/m/Y')}. Los créditos se reinician cuando empiece ese mes.";
    }

    /**
     * Lista las membresías del cliente a las que se puede imputar un pago, para el selector.
     *
     * Precondiciones:
     * - $client existe en la base.
     *
     * Postcondiciones:
     * - Devuelve "id => texto" con las membresías activas o pausadas y las congeladas que deben un
     *   saldo (ver Membership::chargeable()), la de inicio más reciente
     *   primero, con el texto de getMembershipLabel().
     * - No modifica datos.
     *
     * @return array<int, string>
     */
    private static function getPayableMembershipOptions(Client $client): array
    {
        // Consulta las membresías del cliente.
        return $client->memberships()
            // Solo a las que se les puede cobrar algo.
            ->chargeable()
            // Trae el plan en la misma tanda para no hacer una consulta por fila.
            ->with('plan')
            // La más reciente primero.
            ->latest('fecha_inicio')
            // Desempata por la creada último.
            ->latest('id')
            // Ejecuta la consulta.
            ->get()
            // Convierte cada membresía en "id => texto".
            ->mapWithKeys(fn (Membership $membership): array => [$membership->id => self::getMembershipLabel($membership)])
            // Lo devuelve como array común.
            ->all();
    }

    /**
     * Texto que identifica una membresía en el modal.
     *
     * Precondiciones:
     * - $membership existe y tiene plan (aunque esté dado de baja).
     *
     * Postcondiciones:
     * - Devuelve plan, vencimiento y estado, por ejemplo "3 días · vence 11/12/2026 · Entrenando".
     * - Si debe un saldo, lo agrega al final: "· debe $ 20.000,00".
     * - No modifica datos.
     */
    private static function getMembershipLabel(Membership $membership): string
    {
        // Lo que debe, si debe algo.
        $balance = $membership->owesBalance()
            ? ' · debe '.Number::currency((float) $membership->saldo_pendiente, in: 'ARS', locale: 'es_AR')
            : '';

        // Une los datos con un punto medio.
        return "{$membership->plan->nombre} · vence {$membership->fecha_vencimiento->format('d/m/Y')} · {$membership->estado->getLabel()}{$balance}";
    }
}
