<?php

namespace App\Console\Commands;

use App\Models\Announcement;
use App\Models\Attendance;
use App\Models\Client;
use App\Models\Membership;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Routine;
use App\Models\SaleItem;
use App\Models\SiteContent;
use App\Models\StockMovement;
use Database\Seeders\DemoAnnouncementSeeder;
use Database\Seeders\DemoClientSeeder;
use Database\Seeders\DemoKioskSeeder;
use Database\Seeders\DemoRoutineSeeder;
use Database\Seeders\DemoSiteContentSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

#[Signature('demo:remove {--force : No pide confirmación}')]
#[Description('Borra definitivamente los clientes, rutinas, anuncios y productos de ejemplo que carga el seed')]
class RemoveDemoData extends Command
{
    /**
     * Borra los datos de ejemplo antes de empezar a operar con socios reales.
     *
     * Los clientes de ejemplo tienen DNI conocidos (están en el código), así que mientras existan
     * cualquiera puede entrar al portal con ellos. Se corre a mano: "php artisan demo:remove".
     *
     * Precondiciones:
     * - Las migraciones están corridas.
     *
     * Postcondiciones:
     * - Ya no existen los clientes de ejemplo (ver DemoClientSeeder::DNIS), tampoco los dados de
     *   baja, ni sus membresías, pagos, asistencias y anuncios cerrados. Solo se borra un cliente
     *   si conserva el DNI y el email de ejemplo (demo<DNI>@example.com): si alguien le cambió el
     *   email desde el panel, se lo considera real y no se toca.
     *   Sus rutinas y su progreso se van con ellos.
     * - Ya no existen las plantillas de rutina de ejemplo (ver DemoRoutineSeeder::TEMPLATES), tampoco las
     *   dadas de baja. Las copias que tenga un cliente real y el catálogo de ejercicios se conservan.
     * - Ya no existen los anuncios de ejemplo (ver DemoAnnouncementSeeder::TITLES) ni sus dos banners.
     * - Ya no existe el contenido de ejemplo de la página pública (ver
     *   DemoSiteContentSeeder::isUntouched()): solo se borra una sección si sigue igual al
     *   ejemplo; si alguien la editó desde el panel, se la considera real y no se toca.
     * - Ya no existen los productos de ejemplo del kiosco (ver DemoKioskSeeder), tampoco los dados de
     *   baja, ni sus movimientos de stock. No se borran los que tienen ventas ni los que alguien
     *   editó (otro nombre o precio): los informa, para revisarlos a mano.
     * - Ya no existen las categorías de ejemplo que quedaron sin ningún producto.
     * - No toca ningún otro cliente, anuncio, producto, plan ni cuenta del personal.
     * - Sin --force pide confirmación; si se responde que no, no borra nada.
     * - Para que un seed posterior no los vuelva a crear, SEED_DEMO_DATA no tiene que estar en
     *   true en el .env (ver config/gym.php).
     *
     * @return int Command::SUCCESS.
     */
    public function handle(): int
    {
        // Es un borrado definitivo: pide confirmación salvo que venga --force.
        if (! $this->option('force') && ! $this->confirm('Se van a borrar definitivamente los clientes, rutinas, anuncios y productos de ejemplo. ¿Seguir?')) {
            // Sale sin tocar nada.
            $this->components->info('No se borró nada.');

            return self::SUCCESS;
        }

        // Ids de los clientes de ejemplo, incluidos los dados de baja.
        $clientIds = Client::withTrashed()
            // Solo los DNI que carga el seeder.
            ->whereIn('dni', DemoClientSeeder::DNIS)
            ->get()
            // Y solo si conservan el email de ejemplo.
            ->filter(fn (Client $client): bool => $client->email === DemoClientSeeder::emailFor($client->dni))
            ->modelKeys();

        // Todo o nada: si algo falla no queda un cliente a medio borrar.
        $announcements = DB::transaction(function () use ($clientIds): int {
            // Primero lo que depende del cliente, en el orden que exigen las claves foráneas.
            Attendance::query()->whereIn('client_id', $clientIds)->delete();
            Payment::query()->whereIn('client_id', $clientIds)->delete();
            Membership::query()->whereIn('client_id', $clientIds)->delete();
            // Después los clientes, de forma definitiva (no como baja).
            Client::withTrashed()->whereIn('id', $clientIds)->forceDelete();
            // Plantillas de rutina de ejemplo, por nombre (las rutinas de los clientes se fueron con ellos).
            Routine::withTrashed()->where('es_plantilla', true)->whereIn('nombre', array_keys(DemoRoutineSeeder::TEMPLATES))->forceDelete();

            // Anuncios de ejemplo, por título.
            return Announcement::query()->whereIn('titulo', DemoAnnouncementSeeder::TITLES)->delete();
        });

        // Secciones de la página pública que siguen con el contenido de ejemplo, sin tocar.
        SiteContent::query()->get()
            ->filter(fn (SiteContent $content): bool => DemoSiteContentSeeder::isUntouched($content))
            ->each->delete();

        // Productos de ejemplo del kiosco: los que se borraron y los que hay que revisar.
        [$products, $kept] = $this->removeKioskProducts();

        // Banners de ejemplo copiados al disco público.
        Storage::disk('public')->delete(array_map(
            fn (string $file): string => 'announcements/'.$file,
            DemoAnnouncementSeeder::BANNERS,
        ));

        // Informa cuánto borró.
        $this->components->info('Clientes de ejemplo borrados: '.count($clientIds).'. Anuncios de ejemplo borrados: '.$announcements.'. Productos de ejemplo borrados: '.$products.'.');

        // Avisa los que no se tocaron.
        if ($kept !== []) {
            // Con el nombre, porque el SKU no se ve en el panel.
            $this->components->warn('Productos de ejemplo que no se borraron porque tienen ventas o fueron editados: '.implode(', ', $kept).'. Si no los usás, dalos de baja desde Kiosco → Productos.');
        }

        return self::SUCCESS;
    }

    /**
     * Borra los productos de ejemplo del kiosco y las categorías de ejemplo que quedan vacías.
     *
     * Precondiciones:
     * - Existen las tablas del kiosco.
     *
     * Postcondiciones:
     * - Se borraron, con sus movimientos de stock, los productos de ejemplo sin ventas y sin editar
     *   (ver DemoKioskSeeder::isUntouched()), incluidos los dados de baja.
     * - Se borraron las categorías de ejemplo sin ningún producto, contando los dados de baja.
     * - Todo se guarda junto: si algo falla, no se borra nada.
     *
     * @return array{0: int, 1: list<string>} Cuántos borró y los nombres de los que dejó.
     */
    private function removeKioskProducts(): array
    {
        // Productos, movimientos y categorías, o todo o nada.
        return DB::transaction(function (): array {
            // Productos con SKU de ejemplo, separados en borrables y a revisar.
            [$removable, $kept] = Product::withTrashed()
                ->where('sku', 'like', DemoKioskSeeder::SKU_PREFIX.'%')
                ->orderBy('sku')
                ->get()
                ->partition(fn (Product $product): bool => DemoKioskSeeder::isUntouched($product)
                    && ! SaleItem::query()->where('product_id', $product->getKey())->exists());

            // Primero los movimientos, por la clave foránea; después los productos, de forma definitiva.
            StockMovement::query()->whereIn('product_id', $removable->modelKeys())->delete();
            $removable->each(fn (Product $product) => $product->forceDelete());

            // Categorías de ejemplo en las que no queda nada, ni siquiera dado de baja.
            ProductCategory::query()
                ->whereIn('nombre', DemoKioskSeeder::CATEGORIES)
                ->whereDoesntHave('products', fn (Builder $query): Builder => $query->withTrashed())
                ->delete();

            // Cuántos se fueron y cuáles quedaron.
            return [$removable->count(), $kept->pluck('nombre')->values()->all()];
        });
    }
}
