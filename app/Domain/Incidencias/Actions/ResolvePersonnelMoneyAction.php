<?php

namespace App\Domain\Incidencias\Actions;

use App\Domain\Accesorios\Data\PricingInput;
use App\Domain\Incidencias\Models\EconomicIncident;
use App\Domain\Usuarios\Authorization\AdministrativeReview;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ResolvePersonnelMoneyAction
{
    public function execute(User $actor, EconomicIncident $target, array $data): EconomicIncident
    {
        $v = Validator::make($data, [
            'decision' => ['required', 'in:CONFIRMAR,ANULAR,CONDONAR,PAGADO'],
            'reason' => ['required', 'string', 'min:3', 'max:2000', 'regex:/\S/u'],
            'confirmed' => ['required', 'accepted'], 'request_key' => ['required', 'uuid'],
            'expected_pending' => ['required', 'integer', 'min:0'], 'expected_status' => ['required', 'string'],
            'received' => ['sometimes', 'boolean'], 'payment_id' => ['nullable', 'integer', 'min:0'],
            'amount' => ['nullable'], 'method' => ['nullable', 'in:EFECTIVO,DEPOSITO,QR,SUELDO'],
            'operation_reference' => ['nullable', 'string', 'max:255'], 'destination' => ['nullable', 'string', 'max:255'],
            'salary_period' => ['nullable', 'date_format:Y-m'], 'second_amount' => ['nullable'], 'pin' => ['nullable', 'string'],
        ])->validate();
        app(AdministrativeReview::class)->authorize($actor, 'incidencias.confirmar', $target->user_id);
        $hash = hash('sha256', json_encode([$actor->id, $target->id, $v], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($actor, $target, $v, $hash): EconomicIncident {
            User::whereKey($target->user_id)->lockForUpdate()->firstOrFail();
            $case = EconomicIncident::whereKey($target->id)->lockForUpdate()->firstOrFail();
            $key = 'personnel-money-resolution:'.$v['request_key'];
            if ($old = DB::table('economic_history_events')->where('event_key', $key)->first()) {
                if (! hash_equals(json_decode($old->details, true)['hash'] ?? '', $hash)) {
                    throw ValidationException::withMessages(['reason' => 'Este envío ya se utilizó con otros datos.']);
                }

                return $case;
            }
            if ($case->pending_cents !== (int) $v['expected_pending'] || $case->status !== $v['expected_status']) {
                throw ValidationException::withMessages(['decision' => 'El caso cambió. Cierra esta ventana y revisa el saldo actual.']);
            }
            $before = $case->pending_cents;
            $second = filled($v['second_amount'] ?? null) ? PricingInput::money($v['second_amount'], 'second_amount') : null;
            if ($v['decision'] === 'PAGADO') {
                if (! ($v['received'] ?? false)) {
                    throw ValidationException::withMessages(['received' => 'Verifica el dinero recibido o el descuento salarial realmente aplicado.']);
                }
                if (! empty($v['payment_id'])) {
                    $payment = $case->recoveries()->findOrFail($v['payment_id']);
                    if ($payment->confirmed_at || $payment->rejected_at) {
                        throw ValidationException::withMessages(['payment_id' => 'Este pago ya fue revisado. Revisa el saldo actual.']);
                    }
                    if ($payment->kind !== 'RECUPERACION') {
                        throw ValidationException::withMessages(['payment_id' => 'Un aporte administrativo no cancela la deuda de la cajera.']);
                    }
                    app(ReviewRepaymentReportAction::class)->execute($actor, $payment->id, 'CONFIRMAR', $v['reason'], $second, false, true);
                } else {
                    if ($case->recoveries()->whereNull('confirmed_at')->whereNull('rejected_at')->where('kind', 'RECUPERACION')->exists()) {
                        throw ValidationException::withMessages(['payment_id' => 'Selecciona primero el pago informado pendiente para evitar registrarlo dos veces.']);
                    }
                    if (in_array($case->status, ['DETECTADA', 'EN_REVISION'], true)) {
                        app(ReviewEconomicIncidentAction::class)->execute($actor, $case, 'CONFIRMAR', $v['reason'], $second);
                    }
                    $amount = PricingInput::money($v['amount'] ?? '', 'amount');
                    $payment = app(DeclareRecoveryAction::class)->execute($actor, $case->fresh(), [
                        'request_key' => $v['request_key'], 'kind' => 'RECUPERACION', 'method' => $v['method'] ?? 'EFECTIVO',
                        'amount_cents' => $amount, 'operation_reference' => $v['operation_reference'] ?? null,
                        'destination' => $v['destination'] ?? null, 'salary_period' => $v['salary_period'] ?? null, 'note' => $v['reason'],
                    ]);
                    app(ConfirmRecoveryAction::class)->execute($actor, $payment, true, $v['reason']);
                }
            } else {
                app(ReviewEconomicIncidentAction::class)->execute($actor, $case, $v['decision'], $v['reason'], $second, false, $v['pin'] ?? null);
            }
            app(EconomicHistoryAudit::class)->record($case->id, $actor->id, 'RESOLUCION_DESDE_PERFIL', $key,
                ['hash' => $hash, 'reason' => $v['reason'], 'decision' => $v['decision'], 'before_pending_cents' => $before,
                    'after_pending_cents' => $case->fresh()->pending_cents]);

            return $case->refresh();
        });
    }
}
