<?php

namespace App\Filament\Navigation;

use App\Filament\Pages\Accesorios;
use App\Filament\Pages\Cajas;
use App\Filament\Pages\Comisiones;
use App\Filament\Pages\ControlHorario;
use App\Filament\Pages\Envios;
use App\Filament\Pages\Liquidaciones;
use App\Filament\Pages\Notificaciones;
use App\Filament\Pages\Prestamos;
use App\Filament\Pages\Tarjetas;
use App\Filament\Resources;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Page;

use function Filament\Support\original_request;

/** Presentation only. Every destination retains its existing page or resource authorization. */
final class SidebarNavigation
{
    /** @var array<string, NavigationItem> */
    private array $available = [];

    /** @var array<string, true> */
    private array $used = [];

    public function build(array $navigation): array
    {
        $this->available = $this->used = [];
        $user = auth()->user()?->fresh();
        if (! $user?->is_active || ! $user->can('panel.acceder')) {
            return [];
        }
        $general = [];
        foreach ($navigation as $group) {
            foreach ($group->getItems() as $item) {
                $this->available[$item->getUrl()] = $item;
                if (blank($group->getLabel())) {
                    $general[] = $this->leaf($item);
                    $this->used[$item->getUrl()] = true;
                }
            }
        }

        $catalog = $this->destination(Cajas\CashBoxCatalog::class, 'Mis cajas / Operación');
        $operations = $this->destination(Cajas\CashBoxOperations::class, 'Operación de cajas');
        if ($catalog && $operations) {
            $catalog['active'] = $catalog['active'] || $operations['active'];
            $active = $catalog['active'];
            $catalog['item']->isActiveWhen(fn (): bool => $active);
        }

        $operation = [
            $this->branch('cash', 'Cajas', 'heroicon-o-building-storefront', [
                $catalog ?? $operations,
                $this->branch('cash-history', 'Historiales', 'heroicon-o-clock', [
                    $this->destination(Resources\Cajas\History\CashBoxCloseHistoryResource::class, 'Cierres'),
                    $this->destination(Resources\Liquidaciones\History\LiquidationHistoryResource::class, 'Liquidaciones'),
                ]),
                $this->branch('cash-requests', 'Solicitudes', 'heroicon-o-inbox', [
                    $this->destination(Resources\Cajas\Workflow\CashBoxCorrectionResource::class, 'Correcciones de operaciones'),
                    $this->destination(Resources\Cajas\EarlyRequests\CashBoxEarlyRequestResource::class, 'Cierres anticipados'),
                ]),
                $this->destination(Envios\InternationalTransfers::class, 'Envíos Brasil'),
            ]),
            $this->branch('cards', 'Tarjetas', 'heroicon-o-rectangle-stack', [
                $this->destination(Tarjetas\QuickCardSale::class, 'Venta rápida'),
                $this->destination(Tarjetas\StoreInventory::class, 'Inventario de tienda'),
                $this->destination(Tarjetas\CardStoreCountHistory::class, 'Historiales'),
                $this->destination(Tarjetas\CardSaleCancellations::class, 'Solicitudes de anulación'),
            ]),
            $this->branch('loans', 'Préstamos', 'heroicon-o-currency-dollar', [
                $this->destination(Prestamos\RegisterLoan::class, 'Realizar préstamo'),
                $this->destination(Prestamos\LoanList::class, 'Préstamos registrados'),
                $this->destination(Prestamos\LoanClients::class, 'Clientes'),
                $this->destination(Prestamos\LoanSettings::class, 'Fondo de préstamos'),
            ]),
            $this->branch('accessories', 'Accesorios', 'heroicon-o-shopping-bag', [
                $this->destination(Accesorios\AccessoryQuickSale::class, 'Venta rápida'),
                $this->destination(Accesorios\AccessoryInventory::class, 'Inventario de accesorios'),
                $this->destination(Accesorios\PhoneInventory::class, 'Inventario de teléfonos'),
            ]),
        ];
        $administration = [
            $this->branch('personnel', 'Personal', 'heroicon-o-users', [
                $this->destination(ControlHorario\CashierStatus::class, 'Estado de cajeras / Resolver casos'),
                $this->branch('personnel-shifts', 'Organización de turnos', 'heroicon-o-calendar-days', [
                    $this->destination(ControlHorario\AssignedShifts::class, 'Turnos asignados'),
                    $this->destination(ControlHorario\ShiftCoverages::class, 'Coberturas por día'),
                ]),
                $this->branch('personnel-attendance', 'Asistencia y permisos', 'heroicon-o-clock', [
                    $this->destination(Resources\ControlHorario\TimeIncidents\TimeIncidentResource::class, 'Historial avanzado de atrasos'),
                    $this->destination(Resources\ControlHorario\LeaveRequests\LeaveRequestResource::class, 'Permisos laborales'),
                ]),
            ]),
            $this->branch('finances', 'Finanzas y comisiones', 'heroicon-o-banknotes', [
                $this->destination(Comisiones\CommissionDashboard::class, 'Comisiones por cajera'),
                $this->branch('finances-shortages', 'Faltantes y reposiciones', 'heroicon-o-arrow-path', [
                    $this->destination(Resources\Incidencias\EconomicIncidents\EconomicIncidentResource::class, 'Historial avanzado de faltantes'),
                    $this->destination(Resources\Incidencias\GlobalRecoveries\GlobalRecoveryResource::class, 'Reposiciones'),
                ]),
            ]),
            $this->reports($navigation),
        ];
        $configuration = [
            $this->branch('settings-cash', 'Cajas', 'heroicon-o-building-storefront', [
                $this->destination(Resources\Cajas\CashBoxes\CashBoxResource::class, 'Configuración de cajas'),
                $this->destination(Resources\Cajas\Types\CashBoxTypeResource::class, 'Tipos y plantillas'),
                $this->destination(Liquidaciones\LiquidationSettings::class, 'Reglas y destinos de liquidación', hidden: true),
            ]),
            $this->branch('settings-cards', 'Tarjetas', 'heroicon-o-rectangle-stack', [
                $this->destination(Tarjetas\InventoryPrices::class, 'Precios y reglas de venta', hidden: true),
                $this->destination(Tarjetas\CardCosts::class, 'Costos', hidden: true),
                $this->destination(Tarjetas\CardDepositAccounts::class, 'Cuentas de depósito', hidden: true),
            ]),
            $this->branch('settings-loans', 'Préstamos', 'heroicon-o-currency-dollar', [
                $this->destination(Prestamos\LoanObjectTypes::class, 'Tipos de objeto y reglas'),
            ]),
            $this->branch('settings-accessories', 'Accesorios', 'heroicon-o-shopping-bag', [
                $this->destination(Accesorios\AccessoryCategories::class, 'Categorías', hidden: true),
                $this->destination(Accesorios\PricingConfiguration::class, 'Tipo de cambio'),
            ]),
            $this->branch('settings-commercial', 'Reglas comerciales', 'heroicon-o-calculator', [
                $this->destination(Accesorios\SalesRulesConfiguration::class, 'Descuentos y comisiones'),
            ]),
            $this->branch('settings-personnel', 'Personal', 'heroicon-o-users', [
                $this->destination(ControlHorario\ScheduleSettings::class, 'Control de horarios'),
            ]),
            $this->branch('settings-users', 'Usuarios y acceso', 'heroicon-o-shield-check', [
                $this->destination(Resources\Usuarios\Users\UserResource::class, 'Usuarios'),
                $this->destination(Resources\Usuarios\Roles\RoleResource::class, 'Roles y permisos'),
            ]),
            $this->branch('settings-notifications', 'Notificaciones', 'heroicon-o-bell', [
                $this->destination(Notificaciones\TelegramSettings::class, 'Telegram'),
            ]),
            $this->branch('settings-rates', 'Envíos y tasas', 'heroicon-o-globe-americas', [
                $this->destination(Envios\UsdExchangeRates::class, 'Tasas de cambio'),
                $this->destination(Envios\BrazilExchangeRates::class, 'Tasas de Brasil'),
            ]),
        ];

        $other = [];
        foreach ($this->available as $url => $item) {
            if (! isset($this->used[$url])) {
                $other[] = $this->leaf($item);
            }
        }
        $administration[] = $this->branch('other', 'Otras opciones', 'heroicon-o-squares-2x2', $other);

        return array_values(array_filter([
            $this->branch('general', 'General', null, $general),
            $this->branch('operation', 'Operación', null, $operation),
            $this->branch('administration', 'Administración', null, $administration),
            $this->branch('configuration', 'Configuración', null, $configuration),
        ]));
    }

    private function destination(string $class, string $label, bool $hidden = false): ?array
    {
        if (! $class::canAccess()) {
            return null;
        }
        $url = $class::getUrl();
        $original = $this->available[$url] ?? null;
        if (! $original && ! $hidden) {
            return null;
        }
        $this->used[$url] = true;
        $item = $original ? clone $original : NavigationItem::make($label)->url($url)->icon($class::getNavigationIcon())
            ->isActiveWhen(fn (): bool => original_request()->routeIs($class::getRouteName()));
        $item->label($label);
        if (is_subclass_of($class, Page::class)) {
            $wasActive = $item->isActive();
            $related = match ($class) {
                Cajas\CashBoxCatalog::class => [Cajas\CashBoxOperations::class, Cajas\CashBoxClosingStart::class],
                Tarjetas\QuickCardSale::class => [Tarjetas\CardStoreOpening::class, Tarjetas\CardStoreClosing::class],
                Tarjetas\StoreInventory::class => [Tarjetas\InventoryMovements::class, Tarjetas\EntelDigitalBalances::class, Tarjetas\CardCashDeposits::class, Tarjetas\CardStoreReserves::class],
                Prestamos\LoanList::class => [Prestamos\LoanRecord::class, Prestamos\LoanTermHistory::class],
                Prestamos\LoanSettings::class => [Prestamos\LoanCapitalHistory::class],
                Accesorios\AccessoryInventory::class => [Accesorios\RegisterAccessoryProduct::class],
                Accesorios\PhoneInventory::class => [Accesorios\RegisterPhone::class],
                ControlHorario\CashierStatus::class => [ControlHorario\PersonnelRecord::class],
                default => [],
            };
            $routes = [$class::getRouteName(), ...array_map(fn (string $page): string => $page::getRouteName(), $related)];
            $item->isActiveWhen(fn (): bool => $wasActive || original_request()->routeIs($routes));
        }

        return $this->leaf($item);
    }

    private function reports(array $navigation): ?array
    {
        $items = [];
        foreach ($navigation as $group) {
            if ($group->getLabel() !== 'Reportes') {
                continue;
            }
            foreach ($group->getItems() as $item) {
                $this->used[$item->getUrl()] = true;
                $items[] = $this->leaf($item);
            }
        }

        $reportOrder = ['Resumen general', 'Cajas', 'Transacciones por cajera', 'Tarjetas', 'Préstamos', 'Accesorios y teléfonos'];
        usort($items, function (array $left, array $right) use ($reportOrder): int {
            $leftPosition = array_search($left['item']->getLabel(), $reportOrder, true);
            $rightPosition = array_search($right['item']->getLabel(), $reportOrder, true);

            return ($leftPosition === false ? count($reportOrder) : $leftPosition) <=> ($rightPosition === false ? count($reportOrder) : $rightPosition);
        });

        return $this->branch('reports', 'Reportes', 'heroicon-o-chart-bar-square', $items);
    }

    /** @return array{item: NavigationItem, active: bool} */
    private function leaf(NavigationItem $item): array
    {
        return ['item' => $item, 'active' => $item->isActive()];
    }

    /** @return array{key: string, label: string, icon: ?string, children: list<array>, active: bool}|null */
    private function branch(string $key, string $label, ?string $icon, array $children): ?array
    {
        $children = array_values(array_filter($children));
        if ($children === []) {
            return null;
        }

        return ['key' => $key, 'label' => $label, 'icon' => $icon, 'children' => $children,
            'active' => collect($children)->contains(fn (array $child): bool => $child['active'])];
    }
}
