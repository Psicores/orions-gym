<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Apertura en feriado: un día en que el gimnasio está cerrado para todos, salvo para los invitados
 * que elige el dueño.
 *
 * Los invitados salen de una lista fija (clients.invitado_feriados), con ajustes para cada día. Ese
 * día no se registran ingresos (ver Client::registerAttendance()).
 */
#[Fillable(['fecha', 'desde', 'hasta', 'nota'])]
class HolidayOpening extends Model
{
    /** Lo que ve el socio cuando quiere registrar el ingreso un feriado con apertura. */
    public const string NO_ATTENDANCE_MESSAGE = 'Hoy es feriado: no se registran ingresos ni se descuentan créditos.';

    /**
     * Olvida los avisos ya hechos cuando cambia lo que decían.
     *
     * Precondiciones:
     * - Ninguna: Eloquent lo llama una vez al cargar el modelo.
     *
     * Postcondiciones:
     * - Si cambian la fecha, el horario o la nota de una apertura, todos sus invitados vuelven a
     *   quedar sin avisar: lo que recibieron ya no vale.
     */
    protected static function booted(): void
    {
        // Después de guardar cambios en una apertura existente.
        static::updated(function (HolidayOpening $opening): void {
            // Solo si cambió algo que va en el mensaje.
            if ($opening->wasChanged(['fecha', 'desde', 'hasta', 'nota'])) {
                // Todos quedan pendientes de aviso.
                $opening->clients()->newPivotQuery()->update(['avisado_at' => null]);
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            // Día, sin hora.
            'fecha' => 'date',
        ];
    }

    /**
     * Hora de apertura como "HH:MM".
     *
     * @return Attribute<string, string>
     */
    protected function desde(): Attribute
    {
        // Misma regla que "hasta".
        return self::timeAttribute();
    }

    /**
     * Hora de cierre como "HH:MM".
     *
     * @return Attribute<string, string>
     */
    protected function hasta(): Attribute
    {
        // Misma regla que "desde".
        return self::timeAttribute();
    }

    /**
     * Lee y guarda una hora siempre con el mismo formato.
     *
     * Precondiciones:
     * - El valor es "HH:MM" o "HH:MM:SS".
     *
     * Postcondiciones:
     * - Al leer devuelve "HH:MM"; al escribir guarda "HH:MM:00". Así, volver a guardar la misma hora
     *   no cuenta como un cambio.
     *
     * @return Attribute<string, string>
     */
    private static function timeAttribute(): Attribute
    {
        return Attribute::make(
            // Sin segundos.
            get: fn (?string $value): string => substr((string) $value, 0, 5),
            // Como lo devuelve la base.
            set: fn (string $value): string => substr($value, 0, 5).':00',
        );
    }

    /**
     * Invitados de este día, con la fecha en que se les avisó (pivot->avisado_at).
     *
     * Postcondiciones:
     * - Devuelve la relación, sin ejecutar la consulta. No incluye a los dados de baja.
     *
     * @return BelongsToMany<Client, $this>
     */
    public function clients(): BelongsToMany
    {
        // Une por client_holiday_opening.
        return $this->belongsToMany(Client::class)->withPivot('avisado_at');
    }

    /**
     * Filtra las aperturas que todavía no terminaron.
     *
     * Precondiciones:
     * - La app está en hora argentina, así "hoy" y "ahora" son los del gimnasio.
     *
     * Postcondiciones:
     * - Trae las de días siguientes y la de hoy si no pasó su hora de cierre. No la ejecuta.
     *
     * @param  Builder<HolidayOpening>  $query  Consulta a la que se agrega el filtro.
     */
    #[Scope]
    protected function upcoming(Builder $query): void
    {
        // Agrupado, para que el "o" no se mezcle con otros filtros.
        $query->where(fn (Builder $query): Builder => $query
            // Días que vienen.
            ->whereDate('fecha', '>', today())
            // Hoy, mientras no haya cerrado.
            ->orWhere(fn (Builder $query): Builder => $query
                ->whereDate('fecha', today())
                ->whereTime('hasta', '>', now()->format('H:i:s'))));
    }

    /**
     * Indica si hoy es un feriado con apertura especial.
     *
     * Postcondiciones:
     * - true si hay una apertura cargada para hoy, sin mirar la hora. No modifica nada.
     *
     * @return bool true si hoy no se registran ingresos.
     */
    public static function isToday(): bool
    {
        // Vale todo el día, también antes de abrir y después de cerrar.
        return self::query()->whereDate('fecha', today())->exists();
    }

    /**
     * Indica si el día de la apertura ya pasó.
     *
     * @return bool true desde el día siguiente.
     */
    public function isPast(): bool
    {
        // La de hoy todavía se puede corregir.
        return $this->fecha->isBefore(today());
    }

    /**
     * Día en palabras: "viernes 1 de enero".
     *
     * @return string El día, en castellano y en minúscula.
     */
    public function dayLabel(): string
    {
        // En castellano, sin depender del idioma de la app.
        return $this->fecha->locale('es')->isoFormat('dddd D [de] MMMM');
    }

    /**
     * Ids de los socios de la lista fija.
     *
     * Postcondiciones:
     * - Devuelve los marcados que no están dados de baja, en orden de apellido. No modifica nada.
     *
     * @return list<int> Los ids.
     */
    public static function fixedListIds(): array
    {
        // Solo los que eligió el dueño: nadie entra solo a la lista.
        return Client::query()->where('invitado_feriados', true)->orderBy('apellido')->orderBy('nombre')->pluck('id')->all();
    }

    /**
     * Reemplaza la lista fija de invitados.
     *
     * Precondiciones:
     * - $clientIds son ids de clientes (los que no existan se ignoran).
     *
     * Postcondiciones:
     * - Quedan en la lista solo esos socios; el resto sale. Todo junto o nada.
     * - No cambia las aperturas ya cargadas: cada una conserva sus invitados.
     *
     * @param  array<int|string>  $clientIds  Ids de los socios de la lista.
     */
    public static function replaceFixedList(array $clientIds): void
    {
        // Los que salen y los que entran, o ninguno.
        DB::transaction(function () use ($clientIds): void {
            // Salen los que ya no están elegidos.
            Client::query()->where('invitado_feriados', true)->whereNotIn('id', $clientIds)->update(['invitado_feriados' => false]);
            // Entran los elegidos.
            Client::query()->whereIn('id', $clientIds)->update(['invitado_feriados' => true]);
        });
    }

    /**
     * Anota si a un invitado ya se le avisó.
     *
     * Precondiciones:
     * - Ninguna: si el socio no está invitado, no hace nada.
     *
     * Postcondiciones:
     * - Con $notified true guarda la fecha y hora de ahora; con false lo deja pendiente.
     * - Solo cambia a ese invitado en esta apertura.
     *
     * @param  int  $clientId  Id del invitado.
     * @param  bool  $notified  true si ya se le avisó.
     */
    public function markNotified(int $clientId, bool $notified = true): void
    {
        // Actualiza la invitación, sin crear una si no estaba.
        $this->clients()->updateExistingPivot($clientId, ['avisado_at' => $notified ? now() : null]);
    }

    /**
     * Enlace que abre WhatsApp con el aviso de esta apertura ya escrito para un invitado.
     *
     * Precondiciones:
     * - config('gym.whatsapp.holiday_opening') tiene el texto, con sus reemplazos.
     *
     * Postcondiciones:
     * - Devuelve el enlace wa.me, o null si el socio no aceptó novedades o no tiene un celular
     *   válido. No comprueba que esté invitado ni anota el aviso.
     *
     * @param  Client  $client  Invitado.
     * @return string|null El enlace, o null si no se le puede escribir.
     */
    public function whatsAppUrlFor(Client $client): ?string
    {
        // El socio arma su enlace, con su permiso y su número.
        return $client->newsWhatsAppUrl('holiday_opening', [
            // Día en palabras.
            ':dia' => $this->dayLabel(),
            // Horario.
            ':desde' => $this->desde,
            ':hasta' => $this->hasta,
            // Aclaración, si hay (con el espacio que la separa).
            ':nota' => filled($this->nota) ? ' '.$this->nota : '',
        ]);
    }

    /**
     * Aperturas próximas a las que está invitado un socio.
     *
     * Postcondiciones:
     * - Devuelve las que no terminaron, de la más cercana a la más lejana. No modifica nada.
     *
     * @param  Client  $client  Socio.
     * @return Collection<int, HolidayOpening> Las aperturas (vacía si no está invitado a ninguna).
     */
    public static function upcomingFor(Client $client): Collection
    {
        // Solo donde figura entre los invitados.
        return self::query()
            ->upcoming()
            ->whereHas('clients', fn (Builder $query): Builder => $query->whereKey($client->getKey()))
            ->orderBy('fecha')
            ->get();
    }
}
