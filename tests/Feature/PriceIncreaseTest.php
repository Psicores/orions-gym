<?php

namespace Tests\Feature;

use App\Enums\PaymentMethodEnum;
use App\Enums\PriceTargetEnum;
use App\Filament\Resources\Plans\Actions\IncreasePricesBulkAction;
use App\Filament\Resources\Plans\Pages\ManagePlans;
use App\Models\Membership;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\User;
use App\Services\Pricing\PriceIncrease;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * ORI-16: aumento de precios en lote.
 */
class PriceIncreaseTest extends TestCase
{
    use RefreshDatabase;

    private function plan(string $name, string $list, ?string $cash = null): Plan
    {
        return Plan::factory()->create(['nombre' => $name, 'precio' => $list, 'precio_efectivo' => $cash]);
    }

    /** @return array<string, array{0: string, 1: string, 2: int, 3: string}> */
    public static function increases(): array
    {
        return [
            'exacto' => ['25000.00', '15', 0, '28750.00'],
            'con centavos' => ['0.10', '15', 0, '0.12'],
            'porcentaje con decimales' => ['19999.99', '12.5', 0, '22499.99'],
            'al múltiplo más cercano, hacia abajo' => ['25000.00', '10.1', 100, '27500.00'],
            'al múltiplo más cercano, hacia arriba' => ['25000.00', '11', 500, '28000.00'],
            'el redondeo nunca baja el precio' => ['1200.00', '5', 1000, '2000.00'],
            'ni lo deja igual' => ['20000.00', '1', 1000, '21000.00'],
            'sin cargo sigue sin cargo' => ['0.00', '20', 100, '0.00'],
        ];
    }

    #[DataProvider('increases')]
    public function test_it_calculates_the_new_price(string $price, string $percent, int $rounding, string $expected): void
    {
        $plan = $this->plan('Plan', $price);
        $service = app(PriceIncrease::class);

        $service->apply($service->snapshot([$plan]), $percent, $rounding, PriceTargetEnum::Both);

        $this->assertSame([$expected, null], [$plan->fresh()->precio, $plan->fresh()->precio_efectivo]);
    }

    public function test_an_admin_saves_exactly_what_the_preview_showed(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $three = $this->plan('3 días', '30000', '27000');
        $free = $this->plan('Libre', '45000');
        $other = $this->plan('Otro', '10000');
        $payment = Payment::factory()->create(['membership_id' => Membership::factory()->create(['plan_id' => $three->id]), 'monto' => 30000]);

        Livewire::test(ManagePlans::class)
            ->selectTableRecords([$three, $free])
            ->mountAction(TestAction::make(IncreasePricesBulkAction::class)->table()->bulk())
            ->fillForm(['porcentaje' => '12.5', 'redondeo' => 500, 'precios' => PriceTargetEnum::Both->value])
            ->assertMountedActionModalSee(['$ 34.000', '$ 30.500', '$ 50.500'])
            ->callMountedAction()
            ->assertHasNoFormErrors()
            ->assertNotified('Precios actualizados en 2 planes');

        $this->assertSame(['34000.00', '30500.00'], [$three->fresh()->precio, $three->fresh()->precio_efectivo]);
        // Sin precio en efectivo sigue sin tenerlo, y el no elegido no cambia.
        $this->assertSame(['50500.00', null], [$free->fresh()->precio, $free->fresh()->precio_efectivo]);
        $this->assertSame('10000.00', $other->fresh()->precio);
        // El pago viejo queda igual y el próximo cobro sugiere el precio nuevo.
        $this->assertSame('30000.00', $payment->fresh()->monto);
        $this->assertSame('30500.00', $three->fresh()->priceFor(PaymentMethodEnum::Efectivo));
    }

    public function test_it_can_change_only_one_of_the_prices(): void
    {
        $plan = $this->plan('Plan', '30000', '27000');
        $service = app(PriceIncrease::class);

        $service->apply($service->snapshot([$plan]), 10, 0, PriceTargetEnum::Cash);
        $this->assertSame(['30000.00', '29700.00'], [$plan->fresh()->precio, $plan->fresh()->precio_efectivo]);
        $service->apply($service->snapshot([$plan->fresh()]), 10, 0, PriceTargetEnum::List);
        $this->assertSame(['33000.00', '29700.00'], [$plan->fresh()->precio, $plan->fresh()->precio_efectivo]);
    }

    public function test_it_saves_nothing_if_a_price_changed_after_the_preview(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $first = $this->plan('A', '10000');
        $second = $this->plan('B', '20000');

        $page = Livewire::test(ManagePlans::class)
            ->selectTableRecords([$first, $second])
            ->mountAction(TestAction::make(IncreasePricesBulkAction::class)->table()->bulk())
            ->fillForm(['porcentaje' => '10']);
        // Otro administrador edita un plan con la ventana abierta.
        $second->update(['precio' => 25000]);
        $page->callMountedAction()->assertNotified('No se guardó ningún precio');

        $this->assertSame(['10000.00', '25000.00'], [$first->fresh()->precio, $second->fresh()->precio]);
    }

    public function test_it_rejects_invalid_data(): void
    {
        $service = app(PriceIncrease::class);
        $snapshot = $service->snapshot([$this->plan('Plan', '90000000')]);

        foreach ([[0, 0], [-5, 0], ['abc', 0], [501, 0], [10, 250], [50, 0]] as [$percent, $rounding]) {
            try {
                $service->apply($snapshot, $percent, $rounding, PriceTargetEnum::Both);
                $this->fail("Tenía que rechazar {$percent} % con redondeo {$rounding}.");
            } catch (InvalidArgumentException) {
                $this->assertSame('90000000.00', Plan::query()->sole()->precio);
            }
        }
    }

    public function test_only_admins_see_it(): void
    {
        $this->plan('Plan', '10000');
        $action = TestAction::make(IncreasePricesBulkAction::class)->table()->bulk();

        $this->actingAs(User::factory()->create());
        Livewire::test(ManagePlans::class)->assertActionHidden($action);

        $this->actingAs(User::factory()->admin()->create());
        Livewire::test(ManagePlans::class)->assertActionVisible($action);
    }
}
