<?php

namespace App\Filament\Widgets;

use App\Models\User;
use App\Support\BackupStatus;
use Filament\Widgets\Widget;

/**
 * Aviso arriba de todo en el Escritorio cuando las copias de seguridad no andan. Si andan bien no
 * se muestra, y los profes no lo ven: solo un administrador puede hacer algo al respecto.
 */
class BackupWarning extends Widget
{
    // Antes que los contadores.
    protected static ?int $sort = -1;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.backup-warning';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->isSiteAdmin() && BackupStatus::problem() !== null;
    }

    /** @return array{problem: ?string} */
    protected function getViewData(): array
    {
        return ['problem' => BackupStatus::problem()];
    }
}
