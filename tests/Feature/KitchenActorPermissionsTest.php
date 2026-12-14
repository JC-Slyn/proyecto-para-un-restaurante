<?php

namespace Tests\Feature;

use App\Models\OrdenServicio;
use App\Models\Pedido;
use App\Models\Role;
use App\Models\User;
use App\Services\OrdenServicioManager;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class KitchenActorPermissionsTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('preparationTransitions')]
    public function test_administrator_can_prepare_and_mark_ready_through_http(
        string $initialStatus,
        string $nextStatus,
    ): void {
        $administrator = $this->userWithRole('Administrador');
        $cook = $this->userWithRole('Cocina');
        $serviceOrder = $this->createServiceOrder($administrator, $cook, $initialStatus);
        $historyCount = $serviceOrder->historial()->count();

        $this->actingAs($administrator)
            ->patch(route('cocina.update', $serviceOrder), [
                'estado' => $nextStatus,
                'observacion' => 'Preparación desde administración',
            ])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $serviceOrder->refresh();
        $this->assertSame($nextStatus, $serviceOrder->estado);
        $this->assertSame(
            $initialStatus === 'pendiente' ? $administrator->id_usuario : $cook->id_usuario,
            $serviceOrder->usuario_cocina_id,
        );
        $this->assertNotNull($serviceOrder->fecha_inicio_preparacion);
        if ($nextStatus === 'lista') {
            $this->assertNotNull($serviceOrder->fecha_lista);
        }
        $this->assertSame('enviado', $serviceOrder->pedido->estado);
        $this->assertSame($historyCount + 1, $serviceOrder->historial()->count());
        $this->assertDatabaseHas('historial_estado_orden', [
            'orden_servicio_id' => $serviceOrder->id,
            'estado_anterior' => $initialStatus,
            'estado_nuevo' => $nextStatus,
            'usuario_id' => $administrator->id_usuario,
            'observacion' => 'Preparación desde administración',
        ]);
    }

    #[DataProvider('unauthorizedPreparationActors')]
    public function test_manager_rejects_unauthorized_preparation_actors_without_mutation(
        string $initialStatus,
        string $nextStatus,
        ?string $role,
        bool $active,
        bool $roleActive,
    ): void {
        $administrator = $this->userWithRole('Administrador');
        $cook = $this->userWithRole('Cocina');
        $serviceOrder = $this->createServiceOrder($administrator, $cook, $initialStatus);
        $actor = $role === null ? null : $this->userWithRole($role, $active);
        if ($actor && !$roleActive) {
            $actor->role()->update(['estado' => false]);
        }
        $actorId = $actor?->id_usuario ?? User::max('id_usuario') + 1;
        $before = $this->snapshot($serviceOrder);

        try {
            app(OrdenServicioManager::class)->cambiarEstado($serviceOrder, $nextStatus, $actorId);
            $this->fail('Only an active administrator or cook may prepare an order or mark it ready.');
        } catch (AuthorizationException $exception) {
            $this->assertNotEmpty($exception->getMessage());
        }

        $this->assertSame($before, $this->snapshot($serviceOrder));
    }

    public function test_active_cooks_prepare_and_mark_ready_while_preserving_the_original_responsible_cook(): void
    {
        $administrator = $this->userWithRole('Administrador');
        $preparingCook = $this->userWithRole('Cocina');
        $finishingCook = $this->userWithRole('Cocina');
        $serviceOrder = $this->createServiceOrder($administrator, $preparingCook);

        $this->actingAs($preparingCook)
            ->patch(route('cocina.update', $serviceOrder), ['estado' => 'en_preparacion'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');
        $serviceOrder->refresh();
        $this->assertSame('en_preparacion', $serviceOrder->estado);
        $this->assertSame($preparingCook->id_usuario, $serviceOrder->usuario_cocina_id);
        $this->assertNotNull($serviceOrder->fecha_inicio_preparacion);
        $this->assertNull($serviceOrder->fecha_lista);
        $startedAt = $serviceOrder->fecha_inicio_preparacion->toDateTimeString();

        $this->actingAs($finishingCook)
            ->patch(route('cocina.update', $serviceOrder), ['estado' => 'lista'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');
        $serviceOrder->refresh();

        $this->assertSame('lista', $serviceOrder->estado);
        $this->assertSame($preparingCook->id_usuario, $serviceOrder->usuario_cocina_id);
        $this->assertSame($startedAt, $serviceOrder->fecha_inicio_preparacion->toDateTimeString());
        $this->assertNotNull($serviceOrder->fecha_lista);
        $this->assertNull($serviceOrder->fecha_entrega);
        $this->assertSame('enviado', $serviceOrder->pedido->estado);
        $this->assertSame(3, $serviceOrder->historial()->count());
        $this->assertDatabaseHas('historial_estado_orden', [
            'orden_servicio_id' => $serviceOrder->id,
            'estado_anterior' => 'pendiente',
            'estado_nuevo' => 'en_preparacion',
            'usuario_id' => $preparingCook->id_usuario,
        ]);
        $this->assertDatabaseHas('historial_estado_orden', [
            'orden_servicio_id' => $serviceOrder->id,
            'estado_anterior' => 'en_preparacion',
            'estado_nuevo' => 'lista',
            'usuario_id' => $finishingCook->id_usuario,
        ]);
    }

    public function test_kitchen_board_shows_all_actions_to_administrators_and_only_preparation_to_cooks(): void
    {
        $administrator = $this->userWithRole('Administrador');
        $cook = $this->userWithRole('Cocina');
        $pending = $this->createServiceOrder($administrator, $cook);
        $preparing = $this->createServiceOrder($administrator, $cook, 'en_preparacion');
        $ready = $this->createServiceOrder($administrator, $cook, 'lista');

        $this->actingAs($administrator)
            ->get(route('cocina.index'))
            ->assertOk()
            ->assertSeeFormatted($pending->pedido->codigo)
            ->assertSeeFormatted($preparing->pedido->codigo)
            ->assertSeeFormatted($ready->pedido->codigo)
            ->assertSeeFormatted('Iniciar preparación')
            ->assertSeeFormatted('Marcar como lista')
            ->assertSeeFormatted('Confirmar entrega')
            ->assertSeeFormatted('name="estado" value="cancelada"', false);

        $this->actingAs($cook)
            ->get(route('cocina.index'))
            ->assertOk()
            ->assertSeeFormatted('Iniciar preparación')
            ->assertSeeFormatted('Marcar como lista')
            ->assertDontSeeFormatted('Confirmar entrega')
            ->assertDontSeeFormatted('name="estado" value="cancelada"', false);
    }

    #[DataProvider('cancellableStates')]
    public function test_administrator_can_cancel_from_each_active_kitchen_column(
        string $initialStatus,
        int $historyCount,
    ): void {
        $administrator = $this->userWithRole('Administrador');
        $cook = $this->userWithRole('Cocina');
        $serviceOrder = $this->createServiceOrder($administrator, $cook, $initialStatus);

        $this->actingAs($administrator)
            ->patch(route('cocina.update', $serviceOrder), ['estado' => 'cancelada'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $this->assertSame('cancelada', $serviceOrder->fresh()->estado);
        $this->assertSame(
            $initialStatus === 'pendiente' ? null : $cook->id_usuario,
            $serviceOrder->fresh()->usuario_cocina_id,
        );
        $this->assertSame('cancelado', $serviceOrder->pedido->estado);
        $this->assertNotNull($serviceOrder->pedido->fecha_cierre);
        $this->assertSame($historyCount + 1, $serviceOrder->historial()->count());
        $this->assertDatabaseHas('historial_estado_orden', [
            'orden_servicio_id' => $serviceOrder->id,
            'estado_anterior' => $initialStatus,
            'estado_nuevo' => 'cancelada',
            'usuario_id' => $administrator->id_usuario,
        ]);
    }

    public function test_administrator_can_complete_preparation_and_delivery_while_history_keeps_the_actor(): void
    {
        $administrator = $this->userWithRole('Administrador');
        $cook = $this->userWithRole('Cocina');
        $serviceOrder = $this->createServiceOrder($administrator, $cook);

        foreach (['en_preparacion', 'lista', 'entregada'] as $status) {
            $this->actingAs($administrator)
                ->patch(route('cocina.update', $serviceOrder), ['estado' => $status])
                ->assertSessionHasNoErrors()
                ->assertSessionHas('success');
        }

        $serviceOrder->refresh();
        $this->assertSame('entregada', $serviceOrder->estado);
        $this->assertSame($administrator->id_usuario, $serviceOrder->usuario_cocina_id);
        $this->assertNotNull($serviceOrder->fecha_inicio_preparacion);
        $this->assertNotNull($serviceOrder->fecha_lista);
        $this->assertNotNull($serviceOrder->fecha_entrega);
        $this->assertSame('cerrado', $serviceOrder->pedido->estado);
        $this->assertNotNull($serviceOrder->pedido->fecha_cierre);
        $this->assertSame(
            ['pendiente', 'en_preparacion', 'lista', 'entregada'],
            $serviceOrder->historial()->orderBy('id')->pluck('estado_nuevo')->all(),
        );
        $this->assertSame(
            [$administrator->id_usuario],
            $serviceOrder->historial()->pluck('usuario_id')->unique()->values()->all(),
        );
    }

    public function test_responsible_label_and_name_are_hidden_on_cards_without_removing_stored_actor_or_history(): void
    {
        $administrator = $this->userWithRole('Administrador');
        $cookViewer = $this->userWithRole('Cocina');
        $responsible = $this->userWithRole('Cocina');
        $responsible->update(['nombre' => 'Responsable interno exclusivo']);
        $pending = $this->createServiceOrder($administrator, $responsible);
        $serviceOrder = $this->createServiceOrder($administrator, $responsible, 'en_preparacion');
        $ready = $this->createServiceOrder($administrator, $responsible, 'lista');
        $orders = [$pending, $serviceOrder, $ready];
        $before = array_map(fn($order) => $this->snapshot($order), $orders);

        foreach (['administrador' => $administrator, 'cocina' => $cookViewer] as $role => $viewer) {
            $response = $this->actingAs($viewer)
                ->get(route('cocina.index'))
                ->assertOk()
                ->assertSeeFormatted($pending->pedido->codigo)
                ->assertSeeFormatted($serviceOrder->pedido->codigo)
                ->assertSeeFormatted($ready->pedido->codigo)
                ->assertDontSeeFormatted('Responsable:')
                ->assertDontSeeFormatted('kitchen-responsible', false)
                ->assertDontSeeFormatted($responsible->nombre);

            if (getenv('SOFFY_RENDER_FIXTURES') === '1') {
                $directory = storage_path('framework/testing/kitchen-access');
                File::ensureDirectoryExists($directory);
                File::put($directory . '/' . $role . '.html', $response->getContent());
            }
        }

        $this->assertSame($before, array_map(fn($order) => $this->snapshot($order), $orders));
        $this->assertSame($responsible->id_usuario, $serviceOrder->fresh()->usuario_cocina_id);
        $this->actingAs($administrator)
            ->get(route('ordenes.index', ['ver' => $serviceOrder]))
            ->assertOk()
            ->assertSeeFormatted($responsible->nombre);
    }

    public function test_administrator_can_deliver_using_the_route_shown_on_the_kitchen_card(): void
    {
        $administrator = $this->userWithRole('Administrador');
        $cook = $this->userWithRole('Cocina');
        $serviceOrder = $this->createServiceOrder($administrator, $cook, 'lista');

        $this->actingAs($administrator)
            ->get(route('cocina.index'))
            ->assertOk()
            ->assertSeeFormatted('action="' . route('ordenes.deliver', $serviceOrder) . '"', false);
        $this->patch(route('ordenes.deliver', $serviceOrder))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $this->assertSame('entregada', $serviceOrder->fresh()->estado);
        $this->assertSame($cook->id_usuario, $serviceOrder->fresh()->usuario_cocina_id);
        $this->assertSame('cerrado', $serviceOrder->pedido->estado);
        $this->assertSame(4, $serviceOrder->historial()->count());
        $this->assertDatabaseHas('historial_estado_orden', [
            'orden_servicio_id' => $serviceOrder->id,
            'estado_anterior' => 'lista',
            'estado_nuevo' => 'entregada',
            'usuario_id' => $administrator->id_usuario,
        ]);
    }

    #[DataProvider('invalidAdministratorTransitions')]
    public function test_administrator_cannot_skip_repeat_or_reverse_kitchen_states(
        string $initialStatus,
        string $nextStatus,
    ): void {
        $administrator = $this->userWithRole('Administrador');
        $cook = $this->userWithRole('Cocina');
        $serviceOrder = $this->createServiceOrder($administrator, $cook, $initialStatus);
        $before = $this->snapshot($serviceOrder);

        $this->actingAs($administrator)
            ->patchJson(route('cocina.update', $serviceOrder), ['estado' => $nextStatus])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('estado');

        $this->assertSame($before, $this->snapshot($serviceOrder));
    }

    public function test_waiter_cannot_open_the_kitchen_board_or_execute_its_actions(): void
    {
        $administrator = $this->userWithRole('Administrador');
        $cook = $this->userWithRole('Cocina');
        $waiter = $this->userWithRole('Mesero');
        $serviceOrder = $this->createServiceOrder($administrator, $cook);
        $before = $this->snapshot($serviceOrder);

        $this->actingAs($waiter)->get(route('cocina.index'))->assertForbidden();
        foreach (['en_preparacion', 'lista', 'entregada', 'cancelada'] as $state) {
            $this->patchJson(route('cocina.update', $serviceOrder), ['estado' => $state])->assertForbidden();
        }

        $this->assertSame($before, $this->snapshot($serviceOrder));
    }

    #[DataProvider('inactiveKitchenActors')]
    public function test_inactive_users_or_roles_cannot_access_the_board_or_change_orders(
        string $role,
        bool $active,
        bool $roleActive,
    ): void {
        $administrator = $this->userWithRole('Administrador');
        $cook = $this->userWithRole('Cocina');
        $serviceOrder = $this->createServiceOrder($administrator, $cook);
        $actor = $this->userWithRole($role, $active);
        if (!$roleActive) {
            $actor->role()->update(['estado' => false]);
        }
        $before = $this->snapshot($serviceOrder);

        $this->actingAs($actor->fresh())->get(route('cocina.index'))->assertRedirect(route('login'));
        foreach (['en_preparacion', 'lista', 'entregada', 'cancelada'] as $state) {
            $this->actingAs($actor->fresh())
                ->patch(route('cocina.update', $serviceOrder), ['estado' => $state])
                ->assertRedirect(route('login'));
        }

        $this->assertSame($before, $this->snapshot($serviceOrder));
    }

    public static function cancellableStates(): array
    {
        return ['pending' => ['pendiente', 1], 'preparing' => ['en_preparacion', 2], 'ready' => ['lista', 3]];
    }

    public static function invalidAdministratorTransitions(): array
    {
        return [
            'skip preparation' => ['pendiente', 'lista'],
            'skip to delivery' => ['pendiente', 'entregada'],
            'skip ready' => ['en_preparacion', 'entregada'],
            'repeat preparation' => ['en_preparacion', 'en_preparacion'],
            'repeat ready' => ['lista', 'lista'],
            'reverse preparation' => ['lista', 'en_preparacion'],
        ];
    }

    public static function inactiveKitchenActors(): array
    {
        return [
            'inactive administrator' => ['Administrador', false, true],
            'inactive administration role' => ['Administrador', true, false],
            'inactive cook' => ['Cocina', false, true],
            'inactive kitchen role' => ['Cocina', true, false],
        ];
    }

    public static function preparationTransitions(): array
    {
        return [
            'start preparation' => ['pendiente', 'en_preparacion'],
            'mark ready' => ['en_preparacion', 'lista'],
        ];
    }

    public static function unauthorizedPreparationActors(): iterable
    {
        $actors = [
            'waiter' => ['Mesero', true, true],
            'inactive administrator' => ['Administrador', false, true],
            'inactive administration role' => ['Administrador', true, false],
            'inactive cook' => ['Cocina', false, true],
            'inactive kitchen role' => ['Cocina', true, false],
            'missing user' => [null, true, true],
        ];

        foreach (self::preparationTransitions() as $transition => $statuses) {
            foreach ($actors as $actor => $attributes) {
                yield $transition . ' by ' . $actor => [...$statuses, ...$attributes];
            }
        }
    }

    private function userWithRole(string $role, bool $active = true): User
    {
        return User::factory()->create([
            'id_rol' => Role::where('nombre', $role)->value('id'),
            'estado' => $active,
        ]);
    }

    private function createServiceOrder(User $sender, User $cook, string $status = 'pendiente'): OrdenServicio
    {
        $pedido = Pedido::create([
            'codigo' => 'PED-ACTOR-' . (Pedido::count() + 1),
            'usuario_id' => $sender->id_usuario,
            'tipo' => 'llevar',
            'estado' => 'enviado',
            'fecha_hora' => now(),
            'total' => 0,
        ]);
        $manager = app(OrdenServicioManager::class);
        $serviceOrder = $manager->enviar($pedido, $sender->id_usuario);

        if (in_array($status, ['en_preparacion', 'lista'], true)) {
            $manager->cambiarEstado($serviceOrder, 'en_preparacion', $cook->id_usuario);
        }
        if ($status === 'lista') {
            $manager->cambiarEstado($serviceOrder, 'lista', $cook->id_usuario);
        }

        return $serviceOrder->fresh();
    }

    private function snapshot(OrdenServicio $serviceOrder): array
    {
        return [
            'order' => $serviceOrder->fresh()->getAttributes(),
            'pedido' => $serviceOrder->pedido()->firstOrFail()->getAttributes(),
            'history' => $serviceOrder
                ->historial()
                ->orderBy('id')
                ->get()
                ->map(fn($entry) => $entry->getAttributes())
                ->all(),
        ];
    }
}
