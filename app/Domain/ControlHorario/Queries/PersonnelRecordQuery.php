<?php

namespace App\Domain\ControlHorario\Queries;

use App\Domain\Cajas\Models\CashBoxOperation;
use App\Domain\Cajas\Models\CashBoxSession;
use App\Domain\ControlHorario\Models\CashBoxScheduleEvent;
use App\Domain\ControlHorario\Models\TimeIncident;
use App\Domain\ControlHorario\Models\TimeMovement;
use App\Domain\Incidencias\Queries\PersonnelBalancesQuery;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class PersonnelRecordQuery
{
    public function employee(User $actor, int $id): User
    {
        $actor = User::findOrFail($actor->id);
        abort_unless($actor->is_active && $actor->hasRole('administrador') && $actor->can('controlhorario.revisar') && $actor->can('incidencias.ver_todos'), 403);

        return User::role(['cajera', 'encargado'])->findOrFail($id);
    }

    public function openings(User $actor, int $id): Builder
    {
        $this->employee($actor, $id);
        $latestIncident = TimeIncident::where('user_id', $id)->where('kind', 'RETRASO')
            ->selectRaw('scheduled_workday_id, MAX(id) AS incident_id')->groupBy('scheduled_workday_id');

        return CashBoxScheduleEvent::query()
            ->where('cash_box_schedule_events.user_id', $id)->where('cash_box_schedule_events.kind', 'OPENING')
            ->leftJoin('scheduled_workdays as day', 'day.id', '=', 'cash_box_schedule_events.scheduled_workday_id')
            ->leftJoinSub($latestIncident, 'latest_delay', 'latest_delay.scheduled_workday_id', '=', 'day.id')
            ->leftJoin('time_incidents as delay', 'delay.id', '=', 'latest_delay.incident_id')
            ->select('cash_box_schedule_events.*', 'day.starts_at as scheduled_start', 'delay.status as delay_status', 'delay.real_minutes', 'delay.nominal_minutes', 'delay.pending_minutes', 'delay.calculation as delay_calculation');
    }

    public function activeSessions(User $actor, int $id): Collection
    {
        $this->employee($actor, $id);
        $totals = CashBoxOperation::query()->where('status', 'VIGENTE')
            ->whereIn('cash_box_session_id', $this->activeSessionQuery($id)->select('cash_box_sessions.id'))
            ->selectRaw('cash_box_session_id, COUNT(*) as operation_count, SUM(fee_cents) as registered_fees_cents, MAX(created_at) as last_operation_at')
            ->groupBy('cash_box_session_id');

        return $this->activeSessionQuery($id)->with('box:id,name,type')
            ->leftJoinSub($totals, 'activity', 'activity.cash_box_session_id', '=', 'cash_box_sessions.id')
            ->select('cash_box_sessions.*', 'activity.operation_count', 'activity.registered_fees_cents', 'activity.last_operation_at')
            ->withCasts(['last_operation_at' => 'immutable_datetime'])->orderByDesc('opened_at')->get();
    }

    public function activeOperations(User $actor, int $id): Builder
    {
        $this->employee($actor, $id);

        return CashBoxOperation::query()->whereIn('cash_box_session_id', $this->activeSessionQuery($id)->select('cash_box_sessions.id'))
            ->join('cash_box_sessions as session', 'session.id', '=', 'cash_box_operations.cash_box_session_id')
            ->join('cash_boxes as box', 'box.id', '=', 'session.cash_box_id')
            ->select('cash_box_operations.*', 'box.name as box_name');
    }

    private function activeSessionQuery(int $id): Builder
    {
        return CashBoxSession::where('cash_box_sessions.user_id', $id)
            ->where('cash_box_sessions.status', 'ABIERTA')->whereNotNull('cash_box_sessions.active_slot');
    }

    public function summary(User $actor, int $id): array
    {
        $employee = $this->employee($actor, $id);

        return [
            'employee' => $employee,
            'activeSessions' => $this->activeSessions($actor, $id),
            'time' => app(PersonnelTimePeriodQuery::class)->execute($actor, $employee),
            'money' => app(PersonnelBalancesQuery::class)->execute($actor, $employee),
            'credit' => (int) TimeMovement::where('user_id', $id)->where('bucket', 'CREDITO')->sum('delta_minutes'),
        ];
    }
}
