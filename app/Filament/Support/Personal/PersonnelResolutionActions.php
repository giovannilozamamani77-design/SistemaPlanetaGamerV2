<?php

namespace App\Filament\Support\Personal;

use App\Domain\Comisiones\Queries\AdminCommissionsQuery;
use App\Domain\ControlHorario\Actions\ResolvePersonnelTimeAction;
use App\Domain\ControlHorario\Data\TimeReasonCodes;
use App\Domain\ControlHorario\Models\TimeIncident;
use App\Domain\Incidencias\Actions\ResolvePersonnelMoneyAction;
use App\Domain\Incidencias\Models\EconomicIncident;
use App\Support\Bolivianos;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Str;

class PersonnelResolutionActions
{
    public static function time(): Action
    {
        return PersonnelTable::modal(Action::make('resolverCaso')->label('Resolver caso')->button()->color('primary')->icon('heroicon-o-check-circle')
            ->modalHeading('Resolver atraso o falta')
            ->visible(fn (TimeIncident $record): bool => $record->pending_minutes > 0 || (int) $record->getAttribute('active_deduction_cents') > 0 || in_array($record->status, ['PENDIENTE_MOTIVO', 'PENDIENTE_APROBACION', 'EN_REVISION', 'FALTA_PENDIENTE'], true))
            ->modalDescription(fn (TimeIncident $record): string => 'Pendiente: '.$record->pending_minutes.' minutos. '.(app(AdminCommissionsQuery::class)->canView(auth()->user()) ? 'Descuento de comisiones relacionado: Bs '.Bolivianos::format((int) $record->getAttribute('active_deduction_cents')).'. ' : '').'La caja y sus movimientos no se modifican.')
            ->schema([
                ...self::snapshot('pending_minutes'),
                Hidden::make('expected_deduction')->default(fn (TimeIncident $record): int => (int) $record->getAttribute('active_deduction_cents')),
                Select::make('decision')->label('¿Cómo quieres resolverlo?')->options(function (TimeIncident $record): array {
                    if ($record->pending_minutes === 0) {
                        return ['DEVOLVER_DESCUENTO' => 'Devolver el descuento relacionado; el tiempo ya está resuelto'];
                    }
                    $options = ['CONFIRMAR' => 'Mantener responsabilidad y pendiente', 'INVALIDAR' => 'Quitar: error comprobado o no le corresponde', 'PERDONAR' => 'Perdonar el tiempo pendiente'];
                    if (TimeReasonCodes::justifiable($record->reason_code ?? '')) {
                        $options['JUSTIFICAR'] = 'Aceptar su justificación y quitar el atraso';
                    }

                    return $options;
                })->required()->live()->helperText('Quitar o perdonar deja el pendiente en 0. Mantener no aplica ningún cobro.'),
                Toggle::make('return_deduction')->label('Devolver también el descuento de comisiones relacionado')->default(false)
                    ->visible(fn (Get $get, TimeIncident $record): bool => ! in_array($get('decision'), ['CONFIRMAR', 'DEVOLVER_DESCUENTO'], true) && (int) $record->getAttribute('active_deduction_cents') > 0)
                    ->helperText('La devolución queda en sus comisiones pendientes. No entrega dinero ni borra el descuento original.'),
                ...self::confirmation(),
            ])->action(function (TimeIncident $record, array $data): void {
                app(ResolvePersonnelTimeAction::class)->execute(auth()->user(), $record, $data);
                Notification::make()->title('Caso actualizado')->success()->send();
            }));
    }

    public static function money(): Action
    {
        $paid = fn (Get $get): bool => $get('decision') === 'PAGADO';
        $newPayment = fn (Get $get): bool => $get('decision') === 'PAGADO' && ! $get('payment_id');

        return PersonnelTable::modal(Action::make('resolverCaso')->label('Resolver caso')->button()->color('primary')->icon('heroicon-o-check-circle')
            ->modalHeading('Resolver faltante')
            ->visible(fn (EconomicIncident $record): bool => auth()->user()->can('incidencias.confirmar') && ! in_array($record->status, ['REPUESTA', 'ANULADA', 'CONDONADA', 'CONDONADA_AUTOMATICA_MENOR', 'CARGO_BANCARIO'], true))
            ->modalDescription(fn (EconomicIncident $record): string => ($record->box_label ?: $record->source_module).' · Pendiente: Bs '.Bolivianos::format($record->pending_cents).'. Pagar reduce la deuda personal; no altera los saldos ni el inventario del módulo de origen.')
            ->schema([
                ...self::snapshot('pending_cents'),
                Select::make('decision')->label('¿Cómo quieres resolverlo?')->options(['PAGADO' => 'Registrar pago recibido / verificar el que informó', 'ANULAR' => 'Quitar: era un error o no corresponde', 'CONDONAR' => 'Perdonar el saldo pendiente', 'CONFIRMAR' => 'Mantener responsabilidad y pendiente'])->required()->live(),
                Select::make('payment_id')->label('Pago que verificaste')->options(fn (EconomicIncident $record): array => [0 => 'Nuevo pago recibido'] + $record->recoveries()->where('kind', 'RECUPERACION')->whereNull('confirmed_at')->whereNull('rejected_at')->get()->mapWithKeys(fn ($payment): array => [$payment->id => 'Pago informado: Bs '.Bolivianos::format($payment->amount_cents).' · '.$payment->method])->all())
                    ->default(fn (EconomicIncident $record): int => (int) ($record->recoveries()->where('kind', 'RECUPERACION')->whereNull('confirmed_at')->whereNull('rejected_at')->value('id') ?? 0))->visible($paid)->required($paid)->live(),
                TextInput::make('amount')->label('Importe realmente recibido')->prefix('Bs')->default(fn (EconomicIncident $record): string => Bolivianos::format($record->pending_cents ?: $record->amount_cents))->visible($newPayment)->required($newPayment)->helperText('Si es menor al pendiente quedará como pago parcial.'),
                Select::make('method')->label('Medio verificado')->options(['EFECTIVO' => 'Efectivo', 'QR' => 'QR', 'DEPOSITO' => 'Depósito', 'SUELDO' => 'Descuento de sueldo ya aplicado'])->default('EFECTIVO')->visible($newPayment)->required($newPayment)->live(),
                TextInput::make('operation_reference')->label('Número de operación')->visible(fn (Get $get): bool => $newPayment($get) && in_array($get('method'), ['QR', 'DEPOSITO'], true))->required(fn (Get $get): bool => $newPayment($get) && in_array($get('method'), ['QR', 'DEPOSITO'], true)),
                TextInput::make('destination')->label('Cuenta o destino donde se recibió')->visible(fn (Get $get): bool => $newPayment($get) && in_array($get('method'), ['QR', 'DEPOSITO'], true))->required(fn (Get $get): bool => $newPayment($get) && in_array($get('method'), ['QR', 'DEPOSITO'], true)),
                TextInput::make('salary_period')->label('Mes del sueldo aplicado (AAAA-MM)')->visible(fn (Get $get): bool => $newPayment($get) && $get('method') === 'SUELDO')->required(fn (Get $get): bool => $newPayment($get) && $get('method') === 'SUELDO'),
                TextInput::make('second_amount')->label('Comprueba otra vez el importe original')->prefix('Bs')->visible(fn (EconomicIncident $record): bool => in_array($record->status, ['DETECTADA', 'EN_REVISION'], true) && $record->amount_cents > ($record->policy_snapshot['high_difference_cents'] ?? 10000)),
                TextInput::make('pin')->label('Tu PIN de Administración')->password()->visible(fn (Get $get): bool => in_array($get('decision'), ['ANULAR', 'CONDONAR'], true))->required(fn (Get $get): bool => in_array($get('decision'), ['ANULAR', 'CONDONAR'], true))->length(4),
                Toggle::make('received')->label('Verifiqué el ingreso o el descuento de sueldo realmente aplicado')->visible($paid)->required($paid)->accepted($paid),
                ...self::confirmation(),
            ])->action(function (EconomicIncident $record, array $data): void {
                app(ResolvePersonnelMoneyAction::class)->execute(auth()->user(), $record, $data);
                Notification::make()->title('Caso actualizado')->success()->send();
            }));
    }

    private static function snapshot(string $column): array
    {
        return [Hidden::make('request_key')->default(fn (): string => (string) Str::uuid()),
            Hidden::make('expected_pending')->default(fn ($record): int => $record->{$column}),
            Hidden::make('expected_status')->default(fn ($record): string => $record->status)];
    }

    private static function confirmation(): array
    {
        return [Textarea::make('reason')->label('Motivo o constancia de la solución')->required()->minLength(3)->maxLength(2000),
            Toggle::make('confirmed')->label('Confirmo esta solución y sus efectos')->required()->accepted()];
    }
}
