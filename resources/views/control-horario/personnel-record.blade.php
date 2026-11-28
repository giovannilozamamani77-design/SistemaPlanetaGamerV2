<x-filament-panels::page>
    <p class="text-sm text-gray-500">Resuelve sus atrasos y faltantes desde este perfil. Usa «Resolver caso»; los pagos y las decisiones quedan en el historial. «Otras opciones» conserva las operaciones especiales.</p>
    <section class="pg-admin-profile-header" aria-label="Perfil de {{ $employee->name }}">
        <div class="pg-profile-cover"><span>PLANETA GAMER</span></div>
        <div class="pg-profile-identity">
            <div class="pg-profile-avatar"><span>{{ \Illuminate\Support\Str::of($employee->name)->trim()->substr(0, 2)->upper() }}</span></div>
            <div class="pg-profile-name">
                <span class="pg-profile-eyebrow">ESTADO DE CAJERA · RESOLVER CASOS</span>
                <h2>{{ $employee->name }}</h2>
                <p>{{ $employee->username ? '@'.$employee->username.' · ' : '' }}{{ $employee->getRoleNames()->join(' · ') }}</p>
            </div>
            <x-filament::badge :color="$employee->is_active ? 'success' : 'gray'">{{ $employee->is_active ? 'Cuenta activa' : 'Cuenta inactiva' }}</x-filament::badge>
        </div>
        <div class="pg-profile-footer">
            <span>Historial y resoluciones administrativas</span>
            <span>Día de pago: {{ $employee->salary_pay_day ?? 'sin configurar' }}</span>
        </div>
    </section>
    <x-filament::section>
        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
            <div><p>Tiempo pendiente</p><strong>{{ \App\Support\TimeDuration::format($time['pending']) }}</strong></div>
            <div><p>Crédito disponible</p><strong>{{ \App\Support\TimeDuration::format($credit) }}</strong></div>
            <div><p>Faltantes confirmados pendientes</p><strong>Bs {{ \App\Support\Bolivianos::format($money['pending']) }}</strong></div>
            <div><p>Faltantes en revisión</p><strong>Bs {{ \App\Support\Bolivianos::format($money['under_review']) }}</strong></div>
        </div>
    </x-filament::section>
    <div wire:poll.30s>
        <x-filament::section heading="Cajas abiertas ahora" description="Comisiones vigentes desde la apertura; no incluyen capital ni sobrantes. Actualización cada 30 segundos mientras esta página está visible.">
            <div class="flex justify-end mb-4"><x-filament::button color="gray" wire:click="$refresh" wire:loading.attr="disabled">Actualizar actividad</x-filament::button></div>
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                @forelse ($activeSessions as $session)
                    <x-filament::section :heading="$session->box->name">
                        <div class="flex items-center justify-between gap-2">
                            <x-filament::badge color="success">Abierta</x-filament::badge>
                            <span class="text-sm text-gray-500">Sesión #{{ $session->id }}</span>
                        </div>
                        <p class="mt-2 text-sm">Apertura: {{ $session->opened_at->setTimezone('America/La_Paz')->format('d/m/Y H:i:s') }}</p>
                        <div class="grid grid-cols-2 gap-4 mt-4">
                            <div><p class="text-sm">Registros vigentes</p><strong>{{ (int) $session->operation_count }}</strong></div>
                            <div><p class="text-sm">Comisiones registradas</p><strong>Bs {{ \App\Support\Bolivianos::format((int) $session->registered_fees_cents) }}</strong></div>
                        </div>
                        <p class="mt-3 text-sm text-gray-500">Último registro vigente: {{ $session->last_operation_at?->setTimezone('America/La_Paz')->format('d/m/Y H:i:s') ?? 'Sin registros todavía' }}</p>
                    </x-filament::section>
                @empty
                    <p class="text-sm text-gray-500">Esta persona no tiene cajas abiertas actualmente.</p>
                @endforelse
            </div>
        </x-filament::section>
    </div>

    <div class="flex flex-wrap gap-2">
        @foreach ($this->sections() as $key => $label)
            <x-filament::button wire:click="selectSection('{{ $key }}')" :color="$section === $key ? 'primary' : 'gray'" wire:loading.attr="disabled">{{ $label }}</x-filament::button>
        @endforeach
    </div>
    <p class="text-sm text-gray-500 dark:text-gray-400">Selecciona un registro para ver su detalle o resolverlo. Cada decisión conserva el historial; las faltas se muestran con la clasificación existente del sistema.</p>
    <div wire:key="personnel-section-{{ $section }}">{{ $this->table }}</div>
</x-filament-panels::page>
