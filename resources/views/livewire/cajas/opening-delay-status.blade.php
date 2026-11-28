<div class="pg-workspace-delay-slot" x-data="{ tabVisible: !document.hidden }"
    x-on:visibilitychange.document="tabVisible = !document.hidden; if (tabVisible) $wire.refreshStatus()">
    @if ($active)
        <template x-if="tabVisible">
            <article @if (! in_array($timing['status'], ['EXEMPT', 'PAUSED', 'DISABLED', 'TURN_DISABLED'], true)) wire:poll.30s.visible="refreshStatus" @endif class="pg-workspace-metric pg-opening-delay" role="status" aria-live="polite"
                aria-label="{{ $timing['status'] === 'RECORDED' ? 'Retraso de apertura: '.$timing['registered_delay_minutes'].'m' : (in_array($timing['status'], ['EXEMPT', 'PAUSED', 'DISABLED', 'TURN_DISABLED'], true) ? 'Retraso de apertura: 0m' : 'Retraso: revisión pendiente') }}">
                <span class="pg-workspace-icon"><x-heroicon-o-clock aria-hidden="true" /></span>
                <div>
                    <p>Retraso de apertura</p>
                    @if (in_array($timing['status'], ['EXEMPT', 'PAUSED', 'DISABLED', 'TURN_DISABLED'], true))
                        <strong>0m</strong>
                    @elseif ($timing['status'] === 'RECORDED')
                        <strong>{{ $timing['registered_delay_minutes'] }}m</strong>
                    @else
                        <strong class="pg-delay-pending">Revisión pendiente</strong>
                    @endif
                    <small>Apertura: {{ $timing['reference_opened_at'] ?? $timing['session_opened_at'] }}</small>
                    @if ($timing['administratively_resolved'])
                        <small>Resuelto por Administración</small>
                    @endif
                    @if ($preview)
                        <small>Ejemplo local</small>
                    @endif
                </div>
            </article>
        </template>
    @endif
</div>
