<?php

namespace App\Livewire\Cajas;

use App\Domain\Cajas\Queries\CashBoxSessionTimingQuery;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Livewire\Attributes\Isolate;
use Livewire\Attributes\Locked;
use Livewire\Component;

#[Isolate]
class OpeningDelayStatus extends Component
{
    #[Locked]
    public int $accessId;

    #[Locked]
    public ?array $timing = null;

    #[Locked]
    public bool $active = true;

    #[Locked]
    public bool $preview = false;

    public function mount(int $accessId): void
    {
        $this->accessId = $accessId;
        $this->preview = app()->environment('local') && request()->integer('previewDelay') === 10 && auth()->user()?->hasRole('administrador');
        $this->refreshStatus();
    }

    public function refreshStatus(): void
    {
        if (! $this->active) {
            $this->skipRender();

            return;
        }
        try {
            $user = auth()->user();
            $timing = $user ? app(CashBoxSessionTimingQuery::class)->forAccess($user, $this->accessId) : null;
        } catch (AuthorizationException|ModelNotFoundException) {
            $timing = null;
        }
        if ($timing !== null && $this->preview && app()->environment('local') && $user?->hasRole('administrador')) {
            // Local visual sample only; never persist a time incident or change the session.
            $timing = array_replace($timing, ['status' => 'RECORDED', 'effective_delay_minutes' => 10,
                'registered_delay_minutes' => 20, 'delay_multiplier' => 2, 'multiplier_window' => 30,
                'administratively_resolved' => false, 'is_today' => true]);
        }
        $active = $timing !== null;
        if ($this->timing === $timing && $this->active === $active) {
            $this->skipRender();

            return;
        }
        $this->timing = $timing;
        $this->active = $active;
    }

    public function render(): View
    {
        return view('livewire.cajas.opening-delay-status');
    }
}
