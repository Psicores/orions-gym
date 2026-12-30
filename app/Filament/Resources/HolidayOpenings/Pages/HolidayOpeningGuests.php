<?php

namespace App\Filament\Resources\HolidayOpenings\Pages;

use App\Filament\Resources\Clients\ClientResource;
use App\Filament\Resources\HolidayOpenings\HolidayOpeningResource;
use App\Models\Client;
use App\Models\HolidayOpening;
use Filament\Actions\Action;
use Filament\Resources\Pages\ManageRelatedRecords;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Carbon;

/**
 * Invitados de una apertura en feriado, con el botón para avisarle a cada uno por WhatsApp.
 */
class HolidayOpeningGuests extends ManageRelatedRecords
{
    protected static string $resource = HolidayOpeningResource::class;

    protected static string $relationship = 'clients';

    protected static ?string $breadcrumb = 'Invitados';

    /**
     * Solo administradores, igual que el listado. Filament lo revisa en cada pedido.
     *
     * @param  array<string, mixed>  $parameters  Datos de la página (no se usan).
     * @return bool true si puede verla.
     */
    public static function canAccess(array $parameters = []): bool
    {
        // La misma regla del recurso.
        return HolidayOpeningResource::canAccess();
    }

    /**
     * Título: "Viernes 1 de enero".
     */
    public function getTitle(): string|Htmlable
    {
        // El día de la apertura.
        return ucfirst($this->opening()->dayLabel());
    }

    /**
     * Debajo del título: el horario y la nota.
     */
    public function getSubheading(): string|Htmlable|null
    {
        // La nota solo si hay.
        return "De {$this->opening()->desde} a {$this->opening()->hasta}".(filled($this->opening()->nota) ? '. '.$this->opening()->nota : '');
    }

    /**
     * Botones del encabezado: editar (también los invitados) y borrar.
     *
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            // Editar, sobre esta apertura.
            HolidayOpeningResource::editAction()->record($this->opening())->label('Editar'),
            // Borrar y volver al listado.
            HolidayOpeningResource::deleteAction()->record($this->opening())->successRedirectUrl(HolidayOpeningResource::getUrl('index')),
        ];
    }

    /**
     * Arma la tabla de invitados.
     *
     * Postcondiciones:
     * - Lista los invitados por apellido, con su estado y cuándo se les avisó; si no se les puede
     *   escribir, dice por qué.
     * - "Avisar" abre WhatsApp con el mensaje y anota el aviso. Solo si el socio aceptó novedades,
     *   tiene un celular válido y el día no pasó.
     *
     * @param  Table  $table  Tabla vacía que entrega Filament.
     * @return Table La tabla configurada.
     */
    public function table(Table $table): Table
    {
        return $table
            ->heading('Invitados')
            ->stackedOnMobile()
            ->emptyStateHeading('Sin invitados')
            ->emptyStateDescription('Sumalos desde Editar.')
            // Al tocar una fila se abre la ficha.
            ->recordUrl(fn (Client $record): string => ClientResource::getUrl('view', ['record' => $record]))
            ->columns([
                // Invitado.
                TextColumn::make('apellido')
                    ->label('Cliente')
                    ->extraCellAttributes(['class' => 'orions-stack-title'])
                    ->formatStateUsing(fn (Client $record): string => "{$record->apellido}, {$record->nombre}")
                    ->searchable(['apellido', 'nombre', 'dni']),
                // Cómo está con la cuota: informa, no lo saca de la lista.
                TextColumn::make('estado')
                    ->label('Estado')
                    ->badge(),
                // Situación del aviso.
                TextColumn::make('aviso')
                    ->label('Aviso')
                    ->state(fn (Client $record): string => $this->noticeStatus($record)),
            ])
            ->defaultSort('apellido')
            ->recordActions([
                // Abre WhatsApp y, con el mismo clic, anota el aviso.
                Action::make('notify')
                    ->label(fn (Client $record): string => $record->pivot->avisado_at === null ? 'Avisar' : 'Avisar de nuevo')
                    ->icon(Heroicon::OutlinedChatBubbleLeftRight)
                    ->color(fn (Client $record): string => $record->pivot->avisado_at === null ? 'primary' : 'gray')
                    ->url(fn (Client $record): ?string => $this->opening()->whatsAppUrlFor($record))
                    ->openUrlInNewTab()
                    // El enlace abre solo; esto guarda la marca en esta pantalla.
                    ->alpineClickHandler(fn (Client $record): string => "\$wire.markNotified({$record->id})")
                    ->visible(fn (Client $record): bool => ! $this->opening()->isPast() && $record->canReceiveNewsByWhatsApp())
                    ->tooltip('Abre WhatsApp con el aviso ya escrito.'),
                // Para quien se enteró de otra forma, o si al final no se envió.
                Action::make('toggleNotified')
                    ->label(fn (Client $record): string => $record->pivot->avisado_at === null ? 'Marcar avisado' : 'Quitar marca')
                    ->icon(fn (Client $record): Heroicon => $record->pivot->avisado_at === null ? Heroicon::OutlinedCheck : Heroicon::OutlinedArrowUturnLeft)
                    ->color('gray')
                    ->visible(fn (): bool => ! $this->opening()->isPast())
                    ->action(fn (Client $record) => $this->opening()->markNotified($record->id, $record->pivot->avisado_at === null)),
            ])
            // La lista es corta: sin páginas.
            ->paginated(false);
    }

    /**
     * Anota que se le avisó a un invitado. La llama el clic en "Avisar".
     *
     * Precondiciones:
     * - Hay un administrador con sesión (Filament lo revisa en cada pedido, ver canAccess()).
     *
     * Postcondiciones:
     * - El invitado queda avisado ahora. Si no está invitado, no hace nada.
     *
     * @param  int  $clientId  Id del invitado.
     */
    public function markNotified(int $clientId): void
    {
        // Guarda la marca en la invitación.
        $this->opening()->markNotified($clientId);
    }

    /**
     * Texto de la columna "Aviso".
     *
     * @param  Client  $client  Invitado, con los datos de su invitación.
     * @return string Cuándo se le avisó o qué falta.
     */
    private function noticeStatus(Client $client): string
    {
        return match (true) {
            // Ya avisado, por WhatsApp o a mano.
            $client->pivot->avisado_at !== null => 'Avisado el '.Carbon::parse($client->pivot->avisado_at)->format('d/m H:i'),
            // Sin permiso.
            ! $client->acepta_novedades => 'No aceptó novedades: avisale en persona',
            // Sin número.
            ! $client->hasValidCel() => 'Sin celular válido: avisale en persona',
            // Se le puede escribir.
            default => 'Falta avisarle',
        };
    }

    /**
     * Apertura que se está viendo.
     *
     * @return HolidayOpening La apertura.
     */
    private function opening(): HolidayOpening
    {
        /** @var HolidayOpening $record Registro de la página. */
        $record = $this->getRecord();

        return $record;
    }
}
