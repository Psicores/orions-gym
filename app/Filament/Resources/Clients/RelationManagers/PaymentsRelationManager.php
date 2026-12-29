<?php

namespace App\Filament\Resources\Clients\RelationManagers;

use App\Enums\PaymentMethodEnum;
use App\Filament\Resources\Clients\Actions\CorrectPaymentAction;
use App\Filament\Resources\Clients\Actions\VoidPaymentAction;
use App\Models\Payment;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Number;
use Livewire\Attributes\On;

/**
 * Pestaña "Pagos" dentro de la ficha de un cliente: historial de toda la plata que entregó,
 * con fecha, monto, medio, membresía y quién se la cobró.
 *
 * Los pagos se cargan con la acción "Registrar pago" y no se editan ni se borran, para que el
 * historial de caja no se pueda alterar. Un administrador puede corregir o anular uno mal cargado:
 * el original queda siempre a la vista, tachado y con el motivo.
 */
class PaymentsRelationManager extends RelationManager
{
    protected static string $relationship = 'payments';

    protected static ?string $title = 'Pagos';

    protected static ?string $modelLabel = 'pago';

    protected static ?string $pluralModelLabel = 'pagos';

    /**
     * Arma la tabla con el historial de pagos del cliente.
     *
     * Precondiciones:
     * - Se muestra dentro de la ficha de un cliente existente.
     *
     * Postcondiciones:
     * - Lista solo los pagos de ese cliente, del más nuevo al más viejo.
     * - Muestra fecha y hora, monto en pesos, concepto (cuota o saldo), medio de pago, plan de la membresía (aunque el
     *   plan esté dado de baja) y el usuario que lo cobró.
     * - Los anulados se ven tachados, con quién los anuló y por qué.
     * - Muestra al pie el total cobrado de los pagos listados, sin los anulados.
     * - Permite filtrar por medio de pago.
     * - Los administradores tienen "Corregir" y "Anular" en los pagos vigentes. No ofrece crear,
     *   editar ni borrar pagos.
     *
     * @param  Table  $table  Tabla vacía que entrega Filament.
     * @return Table La tabla configurada con columnas y filtros.
     */
    public function table(Table $table): Table
    {
        // Devuelve la tabla recibida con columnas y filtros cargados.
        return $table
            // Trae en la misma tanda lo que muestra la observación.
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['anuladoPor', 'correccion', 'corrige']))
            // Usa la fecha del pago como título de cada fila en mensajes.
            ->recordTitle(fn (Payment $record): string => 'pago del '.$record->fecha_pago->format('d/m/Y H:i'))
            // Columnas de la tabla.
            ->columns([
                // Cuándo se cobró.
                TextColumn::make('fecha_pago')
                    // Encabezado de la columna.
                    ->label('Fecha')
                    // Formato argentino con hora.
                    ->dateTime('d/m/Y H:i')
                    // Permite ordenar por fecha.
                    ->sortable(),
                // Cuánto se cobró.
                TextColumn::make('monto')
                    // Encabezado de la columna.
                    ->label('Monto')
                    // Formato en pesos argentinos (por ejemplo $ 25.000,50).
                    ->money('ARS', locale: 'es_AR')
                    // Anulados: tachados y en gris.
                    ->color(fn (Payment $record): ?string => $record->isVoided() ? 'gray' : null)
                    ->extraAttributes(fn (Payment $record): array => $record->isVoided() ? ['class' => 'orions-tachado'] : [])
                    // Debajo, qué le pasó.
                    ->description(fn (Payment $record): ?string => match (true) {
                        // Vigente.
                        ! $record->isVoided() => null,
                        // Reemplazado por otro.
                        $record->correccion !== null => 'Corregido',
                        // Anulado sin reemplazo.
                        default => 'Anulado',
                    })
                    // Permite ordenar por monto.
                    ->sortable()
                    // Al pie, suma de los montos listados.
                    ->summarize(
                        // Suma los montos de los pagos que muestra la tabla.
                        Sum::make()
                            // Texto del total.
                            ->label('Total')
                            // Mismo formato en pesos.
                            ->money('ARS', locale: 'es_AR')
                            // Sin los anulados.
                            ->query(fn ($query) => $query->whereNull('anulado_at')),
                    ),
                // Si pagó un mes o lo que debía.
                TextColumn::make('concepto')
                    // Encabezado de la columna.
                    ->label('Concepto')
                    // Etiqueta con nombre y color definidos en el enum.
                    ->badge(),
                // Cómo pagó.
                TextColumn::make('metodo_pago')
                    // Encabezado de la columna.
                    ->label('Medio')
                    // Etiqueta con nombre, color e ícono definidos en el enum.
                    ->badge(),
                // A qué membresía se imputó (se muestra el nombre de su plan).
                TextColumn::make('membership.plan.nombre')
                    // Encabezado de la columna.
                    ->label('Membresía'),
                // Quién cobró.
                TextColumn::make('registradoPor.name')
                    // Encabezado de la columna.
                    ->label('Cobró'),
                // Quién lo anuló y por qué, o a cuál reemplaza.
                TextColumn::make('observacion')
                    // Encabezado de la columna.
                    ->label('Observación')
                    // Arma el texto.
                    ->state(fn (Payment $record): ?string => self::getNote($record))
                    // En varios renglones si es largo.
                    ->wrap()
                    // Texto en los pagos comunes.
                    ->placeholder('—'),
            ])
            // Acciones de cada fila: solo las ven los administradores, en pagos vigentes.
            ->recordActions([
                // Monto o medio mal cargados.
                CorrectPaymentAction::make(),
                // El pago no correspondía.
                VoidPaymentAction::make(),
            ])
            // Al entrar, muestra primero el pago más reciente.
            ->defaultSort('fecha_pago', 'desc')
            // Filtros disponibles en la tabla.
            ->filters([
                // Filtro por medio de pago (efectivo / transferencia).
                SelectFilter::make('metodo_pago')
                    // Texto del filtro.
                    ->label('Medio de pago')
                    // Opciones tomadas del enum.
                    ->options(PaymentMethodEnum::class),
            ]);
    }

    /**
     * Indica si la pestaña es de solo lectura.
     *
     * Filament deja de solo lectura las tablas relacionadas en las páginas de vista, y ocultaría
     * "Corregir" y "Anular". Crear, editar y borrar siguen cerrados por PaymentPolicy.
     *
     * @return bool Siempre false.
     */
    public function isReadOnly(): bool
    {
        // Permite las acciones en la ficha.
        return false;
    }

    /**
     * Texto de la columna "Observación".
     *
     * Postcondiciones:
     * - Pago anulado: quién, cuándo y por qué. Pago que corrige a otro: qué decía el original. Si no,
     *   null. No modifica datos.
     */
    private static function getNote(Payment $payment): ?string
    {
        // Anulado o corregido.
        if ($payment->isVoided()) {
            // Por ejemplo "Ana, 29/12/2026: se cobró dos veces".
            return "{$payment->anuladoPor?->name}, {$payment->anulado_at->format('d/m/Y')}: {$payment->motivo_anulacion}";
        }

        // Reemplaza a otro.
        if ($payment->corrige !== null) {
            // Monto y medio que se habían cargado.
            return 'Corrige un pago de '.Number::currency((float) $payment->corrige->monto, in: 'ARS', locale: 'es_AR').' en '.mb_strtolower($payment->corrige->metodo_pago->getLabel());
        }

        // Pago común.
        return null;
    }

    /**
     * Vuelve a cargar la tabla cuando se registra un pago en otra parte de la página.
     *
     * Precondiciones:
     * - La acción "Registrar pago" emitió el evento "pago-registrado" en esta página.
     *
     * Postcondiciones:
     * - Livewire vuelve a dibujar este componente, así el pago nuevo aparece sin recargar la página.
     * - No modifica datos.
     */
    #[On('pago-registrado')]
    public function refreshAfterPaymentRegistered(): void
    {
        // No hace falta código: atender el evento ya provoca que Livewire redibuje la tabla.
    }
}
