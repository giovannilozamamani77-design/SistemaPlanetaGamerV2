<?php

use App\Filament\Auth\Login;
use App\Filament\Navigation\SidebarNavigation;
use App\Filament\Pages\Accesorios\RegisterAccessoryProduct;
use App\Filament\Pages\Cajas\CashBoxCatalog;
use App\Filament\Pages\Cajas\CashBoxOperations;
use App\Filament\Pages\ControlHorario\AssignedShifts;
use App\Filament\Pages\ControlHorario\PersonnelRecord;
use App\Filament\Pages\ControlHorario\ScheduleSettings;
use App\Filament\Pages\ControlHorario\ShiftCoverages;
use App\Filament\Pages\Tarjetas\InventoryPrices;
use App\Filament\Pages\Usuarios\EditOwnProfile;
use App\Filament\Resources\ControlHorario\ScheduledWorkdays\ScheduledWorkdayResource;
use App\Filament\Resources\Usuarios\Users\Pages\ListUsers;
use App\Filament\Resources\Usuarios\Users\UserResource;
use App\Livewire\Navigation\Sidebar;
use App\Models\User;
use Database\Seeders\Accesorios\AccessoryInventoryPermissionsSeeder;
use Database\Seeders\Accesorios\AccessoryPricingPermissionsSeeder;
use Database\Seeders\Accesorios\AccessorySalesPermissionsSeeder;
use Database\Seeders\Cajas\CajasPermissionsSeeder;
use Database\Seeders\ControlHorario\ControlHorarioPermissionsSeeder;
use Database\Seeders\Incidencias\IncidenciasPermissionsSeeder;
use Database\Seeders\Notificaciones\TelegramPermissionsSeeder;
use Database\Seeders\Prestamos\LoanPermissionsSeeder;
use Database\Seeders\Tarjetas\CardDepositsPermissionsSeeder;
use Database\Seeders\Tarjetas\CardSalesPermissionsSeeder;
use Database\Seeders\Tarjetas\EntelDigitalPermissionsSeeder;
use Database\Seeders\Tarjetas\TarjetasPermissionsSeeder;
use Database\Seeders\Usuarios\UsuariosPermissionsSeeder;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function navigationUser(string $role): User
{
    app(UsuariosPermissionsSeeder::class)->run();
    app(ControlHorarioPermissionsSeeder::class)->run();
    app(IncidenciasPermissionsSeeder::class)->run();
    Filament::setCurrentPanel(Filament::getPanel('inicio'));
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

it('groups current administrative links in order with recurring shifts and dated coverages', function () {
    $this->actingAs(navigationUser('administrador'));
    $groups = collect(Filament::getNavigation());
    $personal = $groups->first(fn ($group) => $group->getLabel() === 'Personal');

    expect(collect($personal->getItems())->map->getLabel()->all())->toBe([
        'Estado de cajeras', 'Turnos asignados', 'Coberturas por día', 'Retrasos y faltas', 'Permisos',
    ]);
    expect(collect($personal->getItems())->values()->get(1)->getUrl())->toBe(AssignedShifts::getUrl());
    expect(collect($personal->getItems())->values()->get(2)->getUrl())->toBe(ShiftCoverages::getUrl());
    $repayments = $groups->first(fn ($group) => $group->getLabel() === 'Reposiciones de caja');
    expect(collect($repayments->getItems())->map->getLabel()->all())->toBe(['Faltantes', 'Reposiciones']);
    expect($groups->first(fn ($group) => $group->getLabel() === 'Administración'))->not->toBeNull();
    $this->get(UserResource::getUrl())->assertOk()->assertSee('pg-brand', false);
});

it('shows a cashier only permitted navigation without administrative groups', function () {
    $this->actingAs(navigationUser('cajera'));
    $groups = collect(Filament::getNavigation());
    $labels = $groups->flatMap(fn ($group) => $group->getItems())->map->getLabel()->all();

    expect($labels)->toContain('Mi perfil')->not->toContain('Usuarios', 'Jornadas programadas', 'Turnos asignados', 'Coberturas por día', 'Permisos', 'Faltantes');
    $this->get(EditOwnProfile::getUrl())->assertOk();
    $this->get(ScheduledWorkdayResource::getUrl())->assertForbidden();
    $this->get(AssignedShifts::getUrl())->assertForbidden();
    $this->get(ShiftCoverages::getUrl())->assertForbidden();
});

it('hides the profile shortcut and keeps the route forbidden when individually restricted', function () {
    $user = navigationUser('cajera');
    $user->restrictedPermissions()->attach(Permission::findByName('perfil.ver', 'web'));
    $this->actingAs($user->fresh());
    $labels = collect(Filament::getNavigation())->flatMap(fn ($group) => $group->getItems())->map->getLabel()->all();

    expect($labels)->not->toContain('Mi perfil');
    $this->get(EditOwnProfile::getUrl())->assertForbidden();
});

it('renders only authorized destinations in the custom sidebar for a cashier', function () {
    $this->actingAs(navigationUser('cajera'));

    Livewire::test(Sidebar::class)
        ->assertSee('Mi perfil')
        ->assertDontSee('Jornadas programadas')
        ->assertDontSee('Turnos asignados')
        ->assertDontSee('Coberturas por día')
        ->assertDontSee('Faltantes')
        ->assertDontSee('Usuarios');
});

it('keeps native table searching and sorting available inside the custom shell', function () {
    $this->actingAs(navigationUser('administrador'));
    $first = User::factory()->create(['name' => 'Ana Navarro']);
    $second = User::factory()->create(['name' => 'Beatriz Soto']);

    Livewire::test(ListUsers::class)
        ->assertCanSeeTableRecords([$first, $second])
        ->searchTable('Ana Navarro')
        ->assertCanSeeTableRecords([$first])
        ->assertCanNotSeeTableRecords([$second])
        ->searchTable('')
        ->sortTable('name')
        ->assertCanSeeTableRecords([$first, $second], inOrder: true);
});

it('escapes the user name while retaining the native profile and logout menu', function () {
    $user = navigationUser('cajera');
    $user->update(['name' => '<img src=x onerror=alert(1)>']);
    $this->actingAs($user);

    Livewire::test(Sidebar::class)
        ->assertSee('&lt;img src=x onerror=alert(1)&gt;', false)
        ->assertDontSee('<img src=x onerror=alert(1)>', false)
        ->assertSee('logout', false);
});

it('keeps an accessible name on navigation links when their visual labels are hidden', function () {
    $this->actingAs(navigationUser('cajera'));

    Livewire::test(Sidebar::class)
        ->assertSee('aria-label="Mi perfil"', false);
});

it('keeps sidebar scroll storage scoped to the signed in user and panel', function () {
    $user = navigationUser('cajera');
    $this->actingAs($user);
    Livewire::test(Sidebar::class)->assertSee('data-sidebar-scroll', false)->assertSee('data-scroll-key="pg-sidebar-scroll:inicio:'.$user->id.':', false);
});

it('puts the daily operation groups first in the requested menu order', function () {
    $user = navigationUser('administrador');
    $this->seed([
        CajasPermissionsSeeder::class,
        TarjetasPermissionsSeeder::class,
        CardSalesPermissionsSeeder::class,
        LoanPermissionsSeeder::class,
        AccessoryInventoryPermissionsSeeder::class,
        AccessorySalesPermissionsSeeder::class,
    ]);
    $this->actingAs($user);

    $groups = collect(Filament::getNavigation())->map->getLabel()->filter()->values();
    $operationGroups = $groups->filter(fn ($label) => in_array($label, ['Cajas', 'Tarjetas', 'Préstamos', 'Accesorios'], true))->values()->all();

    expect($operationGroups)->toBe(['Cajas', 'Tarjetas', 'Préstamos', 'Accesorios']);
});

function nestedNavigationUser(string $role): User
{
    $user = navigationUser($role);
    test()->seed([
        CajasPermissionsSeeder::class,
        TarjetasPermissionsSeeder::class,
        CardSalesPermissionsSeeder::class,
        LoanPermissionsSeeder::class,
        AccessoryInventoryPermissionsSeeder::class,
        AccessorySalesPermissionsSeeder::class,
        AccessoryPricingPermissionsSeeder::class,
        CardDepositsPermissionsSeeder::class,
        EntelDigitalPermissionsSeeder::class,
        TelegramPermissionsSeeder::class,
    ]);
    $user = $user->fresh();
    test()->actingAs($user);

    return $user;
}

function sidebarTree(): array
{
    return app(SidebarNavigation::class)->build(Filament::getNavigation());
}

function sidebarBranch(array $nodes, string $key): ?array
{
    foreach ($nodes as $node) {
        if (($node['key'] ?? null) === $key) {
            return $node;
        }
        if ($child = sidebarBranch($node['children'] ?? [], $key)) {
            return $child;
        }
    }

    return null;
}

function sidebarDestinations(array $nodes): array
{
    $items = [];
    foreach ($nodes as $node) {
        if (isset($node['item'])) {
            $items[] = $node['item'];
        } else {
            $items = [...$items, ...sidebarDestinations($node['children'])];
        }
    }

    return $items;
}

it('organizes the real authorized menu by operation administration and module configuration', function () {
    nestedNavigationUser('administrador');

    $tree = sidebarTree();
    $operation = sidebarBranch($tree, 'operation');
    $configuration = sidebarBranch($tree, 'configuration');
    $items = collect(sidebarDestinations($tree));

    expect(array_column($tree, 'label'))->toBe(['General', 'Operación', 'Administración', 'Configuración']);
    expect(array_column($operation['children'], 'label'))->toBe(['Cajas', 'Tarjetas', 'Préstamos', 'Accesorios']);
    expect(collect(sidebarBranch($tree, 'cash')['children'])->map(fn ($child) => $child['label'] ?? $child['item']->getLabel())->all())->toBe(['Mis cajas / Operación', 'Historiales', 'Solicitudes']);
    expect(sidebarBranch($tree, 'cash-history'))->not->toBeNull();
    expect(sidebarBranch($tree, 'cash-requests'))->not->toBeNull();
    expect(sidebarBranch($configuration['children'], 'settings-accessories')['children'][0]['item']->getLabel())->toBe('Categorías');
    expect($items->map->getUrl()->unique()->count())->toBe($items->count());
    $originalUrls = collect(Filament::getNavigation())->flatMap(fn ($group) => $group->getItems())->map->getUrl();
    expect($originalUrls->diff($items->map->getUrl())->values()->all())->toBe([CashBoxOperations::getUrl()]);
    expect(collect(sidebarBranch($tree, 'reports')['children'])->pluck('item')->map->getLabel()->all())->toBe(['Resumen general', 'Cajas', 'Transacciones por cajera', 'Tarjetas', 'Préstamos', 'Accesorios y teléfonos']);
    expect(collect(sidebarBranch($tree, 'accessories')['children'])->pluck('item')->map->getLabel()->all())->not->toContain('Tipo de cambio');
    expect(collect(sidebarBranch($tree, 'loans')['children'])->pluck('item')->map->getLabel()->all())->not->toContain('Tipos de objeto y reglas');
    Livewire::test(Sidebar::class)->assertSuccessful()->assertSee('Operación')->assertSee('Configuración')->assertSee('Organización de turnos')->assertSee('Finanzas y comisiones');
});

it('keeps restricted links out of nested menus and removes their empty branches', function (string $role) {
    $user = nestedNavigationUser($role);
    $user->restrictedPermissions()->attach(Permission::findByName('cajas.operar', 'web'));
    $this->actingAs($user->fresh());

    $tree = sidebarTree();
    $urls = collect(sidebarDestinations($tree))->map->getUrl()->all();

    expect($urls)->not->toContain(CashBoxCatalog::getUrl(), CashBoxOperations::getUrl(), UserResource::getUrl(), ScheduleSettings::getUrl());
    expect(sidebarBranch($tree, 'settings-users'))->toBeNull();
    expect(sidebarBranch($tree, 'settings-personnel'))->toBeNull();
    expect(sidebarBranch($tree, 'settings-commercial'))->toBeNull();
    $this->get(UserResource::getUrl())->assertForbidden();
    Livewire::test(Sidebar::class)->assertSuccessful()->assertDontSee('Usuarios y acceso')->assertDontSee('Descuentos y comisiones');
})->with(['cajera', 'encargado']);

it('does not surface module configuration to an individually restricted administrator', function () {
    $user = nestedNavigationUser('administrador');
    $user->restrictedPermissions()->attach(Permission::findByName('usuarios.ver', 'web'));
    $this->actingAs($user->fresh());

    $urls = collect(sidebarDestinations(sidebarTree()))->map->getUrl()->all();

    expect($urls)->not->toContain(UserResource::getUrl());
    $this->get(UserResource::getUrl())->assertForbidden();
});

it('marks all parent branches active for an authorized current destination', function () {
    nestedNavigationUser('administrador');
    $item = NavigationItem::make('Usuarios')->url(UserResource::getUrl())->isActiveWhen(fn () => true);
    $group = NavigationGroup::make('Administración')->items([$item]);

    $tree = app(SidebarNavigation::class)->build([$group]);

    expect(sidebarBranch($tree, 'settings-users')['active'])->toBeTrue();
    expect(sidebarBranch($tree, 'configuration')['active'])->toBeTrue();
    $html = view('filament.navigation.branch', ['node' => sidebarBranch($tree, 'settings-users'), 'depth' => 0, 'variant' => 'test', 'navigationSession' => 'test-login-session'])->render();
    expect($html)->toContain('data-active="1"', 'aria-expanded="false"', 'aria-current="page"');
});

it('renders no nested menu for an inactive account', function () {
    $user = nestedNavigationUser('administrador');
    $user->forceFill(['is_active' => false])->save();

    expect(sidebarTree())->toBe([]);
});

it('highlights the appropriate menu for hidden detail forms and configuration pages', function (string $page, string $section, string $branch) {
    nestedNavigationUser('administrador');
    $request = Request::create('/local-menu-test');
    $request->setRouteResolver(fn () => Route::getRoutes()->getByName($page::getRouteName()));
    app()->instance('originalRequest', $request);

    $tree = sidebarTree();

    expect(sidebarBranch($tree, $section)['active'])->toBeTrue();
    expect(sidebarBranch($tree, $branch)['active'])->toBeTrue();
})->with([
    [InventoryPrices::class, 'configuration', 'settings-cards'],
    [RegisterAccessoryProduct::class, 'operation', 'accessories'],
    [PersonnelRecord::class, 'administration', 'personnel'],
]);

it('does not expose hidden card settings after individual permission restriction', function () {
    $user = nestedNavigationUser('administrador');
    $user->restrictedPermissions()->attach(Permission::findByName('tarjetas.precios.editar', 'web'));
    $this->actingAs($user->fresh());

    $urls = collect(sidebarDestinations(sidebarTree()))->map->getUrl()->all();

    expect($urls)->not->toContain(InventoryPrices::getUrl());
    $this->get(InventoryPrices::getUrl())->assertForbidden();
});

it('keeps menu state scoped to one login and resets its namespace after logout and login', function () {
    $user = navigationUser('cajera');
    $user->forceFill(['password' => 'Correcta123!'])->save();
    $login = function () use ($user) {
        Livewire::test(Login::class)->fillForm(['email' => $user->email, 'password' => 'Correcta123!'])
            ->call('authenticate')->assertHasNoFormErrors()->assertRedirect();
        $this->assertAuthenticatedAs($user);
    };
    $readMenuScope = function (): string {
        $html = Livewire::test(Sidebar::class)->html();
        preg_match('/data-scroll-key="([^"]+)"/', $html, $match);
        expect($match)->toHaveKey(1);

        return $match[1];
    };
    $login();
    $first = $readMenuScope();

    expect($readMenuScope())->toBe($first);
    $this->post(route('filament.inicio.auth.logout'))->assertRedirect();
    $this->assertGuest();
    $login();
    $second = $readMenuScope();

    expect($second)->not->toBe($first);
    expect($readMenuScope())->toBe($second);
    $this->assertDatabaseCount('cash_box_operations', 0);
    $this->assertDatabaseCount('cash_box_sessions', 0);
});
