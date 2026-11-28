<?php

namespace App\Domain\ControlHorario\Actions;

use App\Domain\Comisiones\Actions\VoidCommissionDeductionAction;
use App\Domain\Comisiones\Models\CommissionDeduction;
use App\Domain\Comisiones\Queries\CommissionDeductionQuery;
use App\Domain\ControlHorario\Models\TimeIncident;
use App\Domain\Usuarios\Authorization\AdministrativeReview;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ResolvePersonnelTimeAction
{
    public function execute(User $actor, TimeIncident $target, array $data): TimeIncident
    {
        $v = Validator::make($data, [
            'decision' => ['required', 'in:CONFIRMAR,INVALIDAR,PERDONAR,JUSTIFICAR,DEVOLVER_DESCUENTO'],
            'reason' => ['required', 'string', 'min:3', 'max:2000', 'regex:/\S/u'],
            'confirmed' => ['required', 'accepted'], 'request_key' => ['required', 'uuid'],
            'expected_deduction' => ['required', 'integer', 'min:0'], 'expected_pending' => ['required', 'integer', 'min:0'], 'expected_status' => ['required', 'string'],
            'return_deduction' => ['sometimes', 'boolean'],
        ])->validate();
        app(AdministrativeReview::class)->authorize($actor, 'controlhorario.revisar', $target->user_id);
        if ($v['decision'] === 'DEVOLVER_DESCUENTO' || ($v['return_deduction'] ?? false)) {
            app(CommissionDeductionQuery::class)->authorize($actor);
        }
        $hash = hash('sha256', json_encode([$actor->id, $target->id, $v], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($actor, $target, $v, $hash): TimeIncident {
            User::whereKey($target->user_id)->lockForUpdate()->firstOrFail();
            $case = TimeIncident::whereKey($target->id)->lockForUpdate()->firstOrFail();
            $key = 'personnel-time-resolution:'.$v['request_key'];
            if ($old = DB::table('time_history_events')->where('event_key', $key)->first()) {
                if (! hash_equals(json_decode($old->details, true)['hash'] ?? '', $hash)) {
                    throw ValidationException::withMessages(['reason' => 'Este envío ya se utilizó con otros datos.']);
                }

                return $case;
            }
            if ($case->pending_minutes !== (int) $v['expected_pending'] || $case->status !== $v['expected_status']) {
                throw ValidationException::withMessages(['decision' => 'El caso cambió. Cierra esta ventana y revisa el pendiente actual.']);
            }
            if (($v['return_deduction'] ?? false) && $v['decision'] === 'CONFIRMAR') {
                throw ValidationException::withMessages(['return_deduction' => 'La devolución corresponde a una resolución que quita el atraso.']);
            }
            $returnRequested = $v['decision'] === 'DEVOLVER_DESCUENTO' || ($v['return_deduction'] ?? false);
            $deductions = $returnRequested ? CommissionDeduction::where('time_incident_id', $case->id)->doesntHave('reversal')->get() : collect();
            if ($returnRequested && (int) $deductions->sum('amount_cents') !== (int) $v['expected_deduction']) {
                throw ValidationException::withMessages(['return_deduction' => 'El descuento relacionado cambió. Revisa el caso antes de continuar.']);
            }
            $before = $case->pending_minutes;
            if ($v['decision'] !== 'DEVOLVER_DESCUENTO') {
                if (in_array($case->status, ['JUSTIFICADA', 'INVALIDADA', 'PERDONADA', 'SIN_RETRASO', 'PERMISO_AUTORIZADO'], true)) {
                    throw ValidationException::withMessages(['decision' => 'El tiempo ya está resuelto. Solo puedes revisar su descuento relacionado.']);
                }
                app(ReviewTimeIncidentAction::class)->execute($actor, $case, $v['decision'], $v['reason']);
            }
            $returned = 0;
            if ($v['decision'] === 'DEVOLVER_DESCUENTO' || ($v['return_deduction'] ?? false)) {
                foreach ($deductions as $deduction) {
                    app(VoidCommissionDeductionAction::class)->execute($actor, ['deduction_id' => $deduction->id,
                        'reason' => mb_substr($v['reason'], 0, 500), 'confirmed' => true, 'request_key' => (string) Str::uuid()]);
                    $returned += $deduction->amount_cents;
                }
            }
            app(TimeHistoryAudit::class)->record($case->user_id, $actor->id, 'RESOLUCION_DESDE_PERFIL', $key,
                ['incident_id' => $case->id, 'hash' => $hash, 'reason' => $v['reason'], 'decision' => $v['decision'],
                    'before_minutes' => $before, 'after_minutes' => $case->fresh()->pending_minutes, 'returned_commissions_cents' => $returned]);

            return $case->refresh();
        });
    }
}
