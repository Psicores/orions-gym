<?php

namespace App\Filament\Widgets;

use App\Enums\ClientStatusEnum;
use App\Filament\Resources\Clients\Actions\RegisterPaymentAction;
use App\Filament\Resources\Clients\Actions\WhatsAppNoticeAction;
use App\Filament\Resources\Clients\ClientResource;
use App\Models\Client;
use App\Models\Membership;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

/**
 * Lista "Para cobrar" del inicio: clientes con la cuota vencida o por vencer, o que quedaron
 * debiendo una parte, con el botón
 * de cobro en cada fila.
 *
 * Solo lee datos que ya existen; el cobro usa la misma acción que el resto del panel.
 */
class ClientsToCollect extends TableWidget
{
    // Debajo de los contadores.
    protected static ?int $sort = 2;

    // Ocupa todo el ancho del inicio.
    protected int|string|array $columnSpan = 'full';

    /**
     * Arma la tabla de clientes a los que hay que cobrarles o avisarles.
     *
     * Precondiciones:
     * - Existe la tabla clients; el vencimiento de cada cliente se calcula solo a partir de sus
     *   membresías (Client::syncFechaVencimiento()).
     *
     * Postcondiciones:
     * - Lista los clientes activos (no dados de baja) en estado Entrenando, En pausa o Activo
     *   temporal cuyo vencimiento ya pasó o cae dentro de los próximos 7 días, del más urgente
     *   (vencimiento más viejo) al menos urgente. También los que deben un saldo, aunque a su cuota
     *   le falte para vencer; se ordenan por la fecha en que quedaron en pagarlo, si es anterior.
     *   Un Congelado solo aparece si debe un saldo: su cuota no corre, y se ordena por esa fecha.
     *   No incluye Inactivos ni clientes sin vencimiento.
     * - Cada fila muestra cliente y DNI, estado, vencimiento con la aclaración ("Venció hace
     *   5 días", en amarillo si ya pasó), el saldo que debe y el plan vigente, con el botón "Cobrar".
     * - Hacer clic en la fila abre la ficha del cliente.
     * - No modifica datos (salvo al confirmar un cobro).
     *
     * @param  Table  $table  Tabla vacía que entrega Filament.
     * @return Table La tabla configurada.
     */
    public function table(Table $table): Table
    {
        // Devuelve la tabla recibida con consulta, columnas y acciones cargadas.
        return $table
            // Título de la lista.
            ->heading('Para cobrar')
            // En el celular cada cliente es una tarjeta (ver .orions-stack-* en filament/admin/styles.blade.php).
            ->stackedOnMobile()
            // Qué incluye.
            ->description('Cuotas vencidas, las que vencen en los próximos 7 días y saldos pendientes.')
            // Clientes a mostrar.
            ->query(
                Client::query()
                    // Solo los que siguen viniendo o deben (no los inactivos).
                    ->whereIn('estado', [ClientStatusEnum::Entrenando, ClientStatusEnum::EnPausa, ClientStatusEnum::ActivoTemporal, ClientStatusEnum::Congelado])
                    // Con vencimiento cargado.
                    ->whereNotNull('fecha_vencimiento')
                    // Vencido, que vence de acá a 7 días, o que debe una parte.
                    ->where(fn (Builder $query): Builder => $query
                        ->where(fn (Builder $query): Builder => $query
                            ->whereDate('fecha_vencimiento', '<=', today()->addDays(7))
                            // La cuota de un congelado no corre: solo cuenta por su saldo.
                            ->where('estado', '!=', ClientStatusEnum::Congelado))
                        ->orWhereHas('memberships', fn (Builder $query): Builder => $query->owingBalance()))
                    // Saldos en la misma tanda, para no consultar por fila.
                    ->with('owingMemberships')
                    // Fecha del saldo más próximo, para ordenar por lo más urgente.
                    ->addSelect(['proximo_saldo' => Membership::query()
                        ->owingBalance()
                        ->selectRaw('min(saldo_vence)')
                        ->whereColumn('client_id', 'clients.id')]),
            )
            // Al hacer clic en una fila se abre la ficha del cliente.
            ->recordUrl(fn (Client $record): string => ClientResource::getUrl('view', ['record' => $record]))
            // Columnas de la tabla.
            ->columns([
                // Cliente, con el DNI debajo.
                TextColumn::make('apellido')
                    // Encabezado de la columna.
                    ->label('Cliente')
                    // En el celular es el título de la tarjeta.
                    ->extraCellAttributes(['class' => 'orions-stack-title'])
                    // Muestra "Apellido, Nombre".
                    ->formatStateUsing(fn (Client $record): string => "{$record->apellido}, {$record->nombre}")
                    // Debajo, el DNI para distinguir homónimos.
                    ->description(fn (Client $record): string => "DNI {$record->dni}")
                    // Busca por apellido, nombre o DNI.
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(
                        // Agrupa las tres condiciones para no romper los filtros de la consulta base.
                        fn (Builder $query): Builder => $query
                            ->where('apellido', 'like', "%{$search}%")
                            ->orWhere('nombre', 'like', "%{$search}%")
                            ->orWhere('dni', 'like', "%{$search}%"),
                    )),
                // Estado del cliente.
                TextColumn::make('estado')
                    // Encabezado de la columna.
                    ->label('Estado')
                    // Como etiqueta de color.
                    ->badge(),
                // Vencimiento de la cuota.
                TextColumn::make('fecha_vencimiento')
                    // Encabezado de la columna.
                    ->label('Vencimiento')
                    // Formato día/mes/año.
                    ->date('d/m/Y')
                    // Debajo, cuánto falta o hace cuánto venció.
                    ->description(fn (Client $record): ?string => ClientResource::getExpirationHint($record))
                    // Amarillo suave si ya venció.
                    ->color(ClientResource::getExpirationColor(...))
                    // Permite ordenar por vencimiento.
                    ->sortable(),
                // Lo que falta de una cuota pagada en partes.
                TextColumn::make('saldo')
                    // Encabezado de la columna.
                    ->label('Saldo')
                    // Total que debe.
                    ->state(fn (Client $record): ?string => $record->pendingBalance())
                    // En pesos argentinos.
                    ->money('ARS', locale: 'es_AR')
                    // Debajo, cuándo quedó en pagarlo.
                    ->description(fn (Client $record): ?string => ClientResource::getBalanceHint($record))
                    // Amarillo suave: avisa sin alarmar.
                    ->color('warning')
                    // Texto cuando no debe nada.
                    ->placeholder('—'),
                // Plan de la membresía vigente.
                TextColumn::make('currentMembership.plan.nombre')
                    // Encabezado de la columna.
                    ->label('Plan')
                    // Texto cuando no tiene membresía vigente.
                    ->placeholder('—'),
            ])
            // Primero los más urgentes: la fecha más vieja entre el vencimiento y la del saldo (en un congelado, solo la del saldo).
            ->defaultSort(fn (Builder $query): Builder => $query->orderByRaw(
                'case when proximo_saldo is not null and (estado = ? or proximo_saldo < fecha_vencimiento) then proximo_saldo else fecha_vencimiento end',
                [ClientStatusEnum::Congelado->value],
            ))
            // Acciones de cada fila.
            ->recordActions([
                // Cobro rápido, igual que en la tabla de clientes.
                RegisterPaymentAction::make()
                    // Texto corto para la fila.
                    ->label('Cobrar'),
                // Aviso de la cuota por WhatsApp, solo para quien aceptó avisos y tiene celular válido.
                WhatsAppNoticeAction::make()
                    // Texto corto para la fila.
                    ->label('WhatsApp')
                    // En la lista no se muestra deshabilitado: directamente no aparece.
                    ->onlyWhenAvailable(),
            ])
            // Opciones de filas por página.
            ->paginated([5, 10, 25])
            // Arranca mostrando 10.
            ->defaultPaginationPageOption(10)
            // Título cuando no hay nadie en la lista.
            ->emptyStateHeading('Nadie para cobrar')
            // Aclaración cuando no hay nadie en la lista.
            ->emptyStateDescription('No hay cuotas vencidas, por vencer en los próximos 7 días ni saldos pendientes.');
    }
}
