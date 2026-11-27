<?php

use App\Domain\Cajas\Actions\ConfigureCashBoxAction;
use App\Domain\Cajas\Actions\PrepareCashBoxClosingAccessAction;
use App\Domain\Cajas\Data\CashBoxComponents;
use App\Domain\Cajas\Models\CashBox;
use App\Domain\Cajas\Models\CashBoxAccess;
use App\Domain\Cajas\Models\CashBoxSession;
use App\Domain\Cajas\Queries\CashBoxClosingAccessQuery;
use App\Domain\Cajas\Queries\CashBoxSessionTimingQuery;
use App\Domain\Cajas\Queries\LateOpeningNoticeQuery;
use App\Domain\ControlHorario\Actions\DetectTimeIncidentAction;
use App\Domain\ControlHorario\Actions\ProcessCashBoxScheduleEventAction;
use App\Domain\ControlHorario\Actions\SaveScheduledWorkdayAction;
use App\Domain\ControlHorario\Models\CashBoxScheduleEvent;
use App\Domain\ControlHorario\Models\TimeIncident;
use App\Domain\ControlHorario\Queries\ScheduleConfiguration;
use App\Filament\Pages\Cajas\CashBoxOperations;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\Cajas\CajasPermissionsSeeder;
use Database\Seeders\ControlHorario\ControlHorarioPermissionsSeeder;
use Database\Seeders\Usuarios\UsuariosPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    expect(config('database.connections.sqlite.database'))->toBe(':memory:');
    config(['cajas.schedule_controls_enabled' => true]);
    $this->travelTo(CarbonImmutable::parse('2026-11-06 14:17:00', 'America/La_Paz'));
    Filament::setCurrentPanel(Filament::getPanel('inicio'));
});

function c403Setup(): array
{
    app(UsuariosPermissionsSeeder::class)->run();
    app(ControlHorarioPermissionsSeeder::class)->run();
    app(CajasPermissionsSeeder::class)->run();
    $admin = User::factory()->create(['pin_hash' => Hash::make('1234')]);
    $admin->assignRole('administrador');
    $cashier = User::factory()->create(['pin_hash' => Hash::make('1234')]);
    $cashier->assignRole('cajera');
    $box = CashBox::factory()->create(['type' => 'BCP']);
    app(ConfigureCashBoxAction::class)->execute($admin, $box, ['accounts' => ['bcp' => ['name' => 'BCP', 'initial' => '16000'], 'efectivo' => ['name' => 'Efectivo', 'initial' => '0'], 'yape' => ['name' => 'Yape', 'initial' => '0']], 'shifts' => CashBoxComponents::defaultShifts(), 'base_capital' => '16000', 'expected_revision' => $box->revision, 'pin' => '1234', 'reason' => 'Configuración inicial', 'request_key' => (string) Str::uuid()]);

    return [$admin, $cashier, $box->fresh()];
}

it('warns about missing assignment on opening and resuming without inventing a delay or blocking the box', function () {
    [$admin, $cashier, $box] = c403Setup();
    $this->actingAs($cashier);
    $page = Livewire::test(CashBoxOperations::class)->callTableAction('ingresar', $box, data: ['pin' => '1234', 'request_key' => (string) Str::uuid()])
        ->set('openingBalances', ['bcp' => '16000', 'efectivo' => '0', 'yape' => '0'])->call('confirmOpening')->assertHasNoErrors()->assertNotified('Control de horario: revisión necesaria');
    expect(CashBoxSession::sole()->status)->toBe('ABIERTA')->and(TimeIncident::count())->toBe(0);
    Livewire::test(CashBoxOperations::class)->call('resumeBox', $box->id)->assertNotified('Control de horario: revisión necesaria');
});

it('keeps the real delay notice when an afternoon workday is assigned', function () {
    [$admin, $cashier, $box] = c403Setup();
    app(SaveScheduledWorkdayAction::class)->execute($admin, ['user_id' => $cashier->id, 'work_date' => '2026-11-06', 'period' => 'tarde']);
    $this->actingAs($cashier);
    Livewire::test(CashBoxOperations::class)->callTableAction('ingresar', $box, data: ['pin' => '1234', 'request_key' => (string) Str::uuid()])
        ->set('openingBalances', ['bcp' => '16000', 'efectivo' => '0', 'yape' => '0'])->call('confirmOpening')->assertHasNoErrors()->assertActionMounted('lateOpeningNotice');
    expect(TimeIncident::where('kind', 'RETRASO')->sole()->real_minutes)->toBe(2);
    expect(array_sum(CashBoxSession::sole()->current_balances))->toBe(1600000);
});

it('does not warn about missing assignment when schedule controls are paused', function () {
    [$admin, $cashier, $box] = c403Setup();
    config(['cajas.schedule_controls_enabled' => false]);
    $this->actingAs($cashier);
    Livewire::test(CashBoxOperations::class)->callTableAction('ingresar', $box, data: ['pin' => '1234', 'request_key' => (string) Str::uuid()])
        ->set('openingBalances', ['bcp' => '16000', 'efectivo' => '0', 'yape' => '0'])->call('confirmOpening')->assertHasNoErrors()->assertNotNotified('Control de horario: revisión necesaria');
    expect(TimeIncident::count())->toBe(0);
});

it('exempts administrators from schedule notices attendance and early closing even on Sunday', function () {
    [$admin, $cashier, $box] = c403Setup();
    $this->travelTo(CarbonImmutable::parse('2026-11-08 09:00:00', 'America/La_Paz'));
    $admin->givePermissionTo('controlhorario.asistencia.registrar');
    $this->actingAs($admin);
    $page = Livewire::test(CashBoxOperations::class)->callTableAction('ingresar', $box, data: ['pin' => '1234', 'request_key' => (string) Str::uuid()])
        ->set('openingBalances', ['bcp' => '16000', 'efectivo' => '0', 'yape' => '0'])->call('confirmOpening')->assertHasNoErrors()
        ->assertNotNotified('Control de horario: revisión necesaria')->assertActionNotMounted('lateOpeningNotice');
    $session = CashBoxSession::sole();
    expect($session->scheduled_workday_id)->toBeNull();
    expect(CashBoxScheduleEvent::count())->toBe(0);
    $access = CashBoxAccess::sole();
    $pending = CashBoxScheduleEvent::create(['source_key' => 'admin-retry-test', 'user_id' => $admin->id, 'kind' => 'PIN', 'pin_audit_id' => $access->pin_audit_id, 'occurred_at' => now()]);
    app(ProcessCashBoxScheduleEventAction::class)->execute($pending->id);
    expect($pending->fresh()->status)->toBe('SKIPPED');
    $this->assertDatabaseCount('attendances', 0);
    expect(TimeIncident::count())->toBe(0);
    $gate = app(PrepareCashBoxClosingAccessAction::class)->execute($admin, $session->id, 'tarde');
    expect($gate['allowed'])->toBeTrue()->and($gate['early'])->toBeFalse()->and($gate['workday_id'])->toBeNull()->and($gate['message'])->toBeNull();
    expect(app(CashBoxSessionTimingQuery::class)->forSession($session)['status'])->toBe('EXEMPT');
    $page->call('resumeBox', $box->id)->assertNotNotified('Control de horario: revisión necesaria');
    expect(array_sum($session->fresh()->current_balances))->toBe(1600000);
});

it('ignores an inherited workday when the account also becomes administrator without deleting history', function () {
    [$admin, $cashier, $box] = c403Setup();
    $day = app(SaveScheduledWorkdayAction::class)->execute($admin, ['user_id' => $cashier->id, 'work_date' => '2026-11-06', 'period' => 'tarde']);
    $cashier->assignRole('administrador');
    $this->actingAs($cashier);
    expect(app(ScheduleConfiguration::class)->controlsWorkday($day))->toBeFalse();
    Livewire::test(CashBoxOperations::class)->callTableAction('ingresar', $box, data: ['pin' => '1234', 'request_key' => (string) Str::uuid()])
        ->set('openingBalances', ['bcp' => '16000', 'efectivo' => '0', 'yape' => '0'])->call('confirmOpening')->assertHasNoErrors()
        ->assertNotNotified('Control de horario: revisión necesaria')->assertActionNotMounted('lateOpeningNotice');
    $session = CashBoxSession::sole();
    $session->update(['scheduled_workday_id' => $day->id]);
    expect(app(CashBoxClosingAccessQuery::class)->assertAllowed($cashier, $session->id, 'manana')['early'])->toBeFalse();
    expect(app(LateOpeningNoticeQuery::class)->execute($cashier, $session->id))->toBeNull();
    expect(app(DetectTimeIncidentAction::class)->opening($cashier, $day, now()->toImmutable(), 'legacy-admin'))->toBeNull();
    $this->travelTo($day->ends_at->addMinute());
    expect(app(DetectTimeIncidentAction::class)->absence($day))->toBeNull();
    expect(TimeIncident::count())->toBe(0);
    $this->assertModelExists($day);
});
