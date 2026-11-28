<?php

namespace App\Domain\Cajas\Queries;

use App\Domain\Cajas\Models\CashBoxSession;
use App\Domain\Cajas\Services\CashBoxScheduleSafety;
use App\Domain\ControlHorario\Models\CashBoxScheduleEvent;
use App\Domain\ControlHorario\Models\CashBoxWorkdayContinuity;
use App\Domain\ControlHorario\Models\ScheduledWorkday;
use App\Domain\ControlHorario\Models\TimeIncident;
use App\Domain\ControlHorario\Queries\ScheduleConfiguration;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;

/** Read-only projection; the workspace authorizes the session before calling. */
class CashBoxSessionTimingQuery
{
    public function forAccess(User $actor, int $accessId): ?array
    {
        $user = User::findOrFail($actor->id);
        Gate::forUser($user)->authorize('cajas.operar');
        if (! $user->is_active) {
            return null;
        }
        $session = CashBoxSession::query()
            ->join('cash_box_accesses as access', 'access.cash_box_session_id', '=', 'cash_box_sessions.id')
            ->where('access.id', $accessId)->where('access.user_id', $user->id)
            ->where('cash_box_sessions.user_id', $user->id)->where('cash_box_sessions.status', 'ABIERTA')
            ->whereNotNull('cash_box_sessions.active_slot')->select('cash_box_sessions.*')->first();

        return $session ? $this->forSession($session) + ['session_opened_at' => $session->opened_at->setTimezone('America/La_Paz')->format('d/m/Y H:i')] : null;
    }

    public function forSession(?CashBoxSession $session): array
    {
        $empty = ['status' => 'NO_SCHEDULE', 'scheduled_start' => null, 'scheduled_end' => null,
            'delay_minutes' => null, 'effective_delay_minutes' => null, 'registered_delay_minutes' => null, 'delay_multiplier' => null, 'multiplier_window' => null, 'administratively_resolved' => false, 'work_date' => null, 'is_today' => false, 'reference_opened_at' => null, 'reference_is_this_box' => false, 'continuity' => false];

        if ($session && app(ScheduleConfiguration::class)->exempts(User::findOrFail($session->user_id))) {
            return array_replace($empty, ['status' => 'EXEMPT']);
        }

        return app(CashBoxScheduleSafety::class)->attempt(fn (): array => $this->evaluateTiming($session, $empty), array_replace($empty, ['status' => 'PENDING']));
    }

    private function evaluateTiming(?CashBoxSession $session, array $empty): array
    {
        if (! app(ScheduleConfiguration::class)->enabled()) {
            return array_replace($empty, ['status' => 'PAUSED']);
        }
        if ($session && ! app(ScheduleConfiguration::class)->allows($session->cash_box_id)) {
            return array_replace($empty, ['status' => 'DISABLED']);
        }
        if ($session && CashBoxScheduleEvent::where('cash_box_session_id', $session->id)->whereIn('status', ['PENDING', 'FAILED'])->exists()) {
            return array_replace($empty, ['status' => 'PENDING']);
        }
        $continuity = $session ? CashBoxWorkdayContinuity::where('cash_box_session_id', $session->id)
            ->where('user_id', $session->user_id)->orderByDesc('effective_at')->first() : null;
        if ($continuity && $continuity->status !== 'DONE') {
            return array_replace($empty, ['status' => 'PENDING']);
        }
        $dayId = $continuity?->scheduled_workday_id ?? $session?->scheduled_workday_id;
        if (! $dayId) {
            return $empty;
        }
        $day = ScheduledWorkday::whereKey($dayId)->where('user_id', $session->user_id)
            ->first(['id', 'user_id', 'period', 'work_date', 'starts_at', 'ends_at']);
        if (! $day) {
            return $empty;
        }
        if (! app(ScheduleConfiguration::class)->controlsWorkday($day)) {
            return array_replace($empty, ['status' => 'TURN_DISABLED']);
        }
        $incident = TimeIncident::where('scheduled_workday_id', $day->id)->where('user_id', $session->user_id)
            ->where('source_key', 'opening:'.$day->id)->where('kind', 'RETRASO')
            ->first(['real_minutes', 'nominal_minutes', 'status', 'observed_at', 'calculation']);
        $resolved = $incident && in_array($incident->status, ['JUSTIFICADA', 'INVALIDADA', 'PERDONADA'], true);

        return array_replace($empty, [
            'status' => $incident ? 'RECORDED' : 'NOT_EVALUATED',
            'continuity' => $continuity !== null,
            'scheduled_start' => $day->starts_at->setTimezone('America/La_Paz')->format('d/m/Y H:i'),
            'scheduled_end' => $day->ends_at->setTimezone('America/La_Paz')->format('H:i'),
            'delay_minutes' => $incident?->real_minutes,
            'effective_delay_minutes' => $incident ? ($resolved ? 0 : $incident->real_minutes) : null,
            'registered_delay_minutes' => $incident ? ($resolved ? 0 : $incident->nominal_minutes) : null,
            'delay_multiplier' => $incident?->calculation['multiplier'] ?? null,
            'multiplier_window' => $incident?->calculation['window'] ?? null,
            'administratively_resolved' => (bool) $resolved,
            'work_date' => CarbonImmutable::parse($day->work_date, 'America/La_Paz')->format('d/m/Y'),
            'is_today' => $day->work_date === now('America/La_Paz')->toDateString(),
            'reference_opened_at' => $incident?->observed_at?->setTimezone('America/La_Paz')->format('d/m/Y H:i'),
            'reference_is_this_box' => $incident && ($incident->calculation['reference'] ?? null) === 'cash-box-session:'.$session->id,
        ]);
    }
}
