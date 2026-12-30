<?php

namespace App\Livewire;

use App\Models\Client;
use App\Models\MemberReview;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * "Tu opinión" en el portal: el socio califica al gimnasio de 1 a 5 y cuenta su experiencia.
 *
 * La opinión le llega al gimnasio, que decide si la publica en su página (ver MemberReview).
 */
#[Layout('layouts::member')]
#[Title('Tu opinión')]
class MemberReviewForm extends Component
{
    // De 1 a 5; 0 mientras no eligió.
    public int $estrellas = 0;

    // Lo que escribe.
    public string $texto = '';

    // Se pone en true después de guardar, para mostrar el aviso de éxito.
    public bool $saved = false;

    /**
     * Carga la opinión que el socio ya dejó, o las estrellas que tocó en la tarjeta de Inicio.
     *
     * Postcondiciones:
     * - Con opinión: el formulario la muestra. Sin opinión: vacío, con las estrellas de
     *   ?estrellas=N si es un número de 1 a 5. No modifica nada.
     */
    public function mount(): void
    {
        // La que ya dejó.
        $review = $this->client()->review;
        // Lo que tocó en Inicio (cualquier otra cosa vale 0).
        $picked = request()->integer('estrellas');

        // Manda lo guardado.
        $this->estrellas = $review?->estrellas ?? ($picked >= 1 && $picked <= 5 ? $picked : 0);
        $this->texto = $review?->texto ?? '';
    }

    /**
     * Guarda la opinión.
     *
     * Postcondiciones:
     * - Con datos válidos, queda guardada (ver MemberReview::submit()) y $saved en true.
     * - Si no, muestra el error en su campo y no guarda nada.
     *
     * @throws ValidationException Si faltan las estrellas o el texto, o es muy largo.
     */
    public function save(): void
    {
        // Oculta el aviso de un guardado anterior.
        $this->saved = false;
        // Sin espacios en las puntas, para que uno vacío no pase.
        $this->texto = trim($this->texto);

        $this->validate([
            'estrellas' => ['required', 'integer', 'between:1,5'],
            'texto' => ['required', 'string', 'max:'.MemberReview::MAX_LENGTH],
        ], [
            'estrellas.*' => 'Elegí de 1 a 5 estrellas.',
            'texto.required' => 'Contanos algo, aunque sea corto.',
            'texto.max' => 'Es un poco largo: hasta '.MemberReview::MAX_LENGTH.' caracteres.',
        ]);

        // La guarda y avisa.
        MemberReview::submit($this->client(), $this->estrellas, $this->texto);
        $this->saved = true;
    }

    /**
     * Borra la opinión del socio.
     *
     * Postcondiciones:
     * - No queda opinión suya, tampoco en la página pública, y el formulario vuelve vacío.
     * - No lo vuelve a invitar a opinar en Inicio.
     */
    public function delete(): void
    {
        // Ya opinó una vez: la tarjeta de Inicio no insiste.
        $this->client()->dismissReviewInvite();
        // La suya, si todavía existe.
        $this->client()->review()->delete();
        // Formulario limpio.
        $this->reset();
    }

    /**
     * Arma la pantalla.
     *
     * Postcondiciones:
     * - La vista recibe $review (la opinión guardada, o null) y $firma (cómo se vería su nombre).
     *
     * @return View La vista livewire.member-review-form.
     */
    public function render(): View
    {
        // La guardada, leída de nuevo.
        $review = $this->client()->review()->first();
        // Para mostrar la firma antes de guardar.
        $signer = $review ?? new MemberReview;
        $signer->setRelation('client', $this->client());

        return view('livewire.member-review-form', ['review' => $review, 'firma' => $signer->authorName()]);
    }

    /** Socio con la sesión iniciada (lo garantiza la ruta). */
    private function client(): Client
    {
        /** @var Client $client */
        $client = Auth::guard('client')->user();

        return $client;
    }
}
