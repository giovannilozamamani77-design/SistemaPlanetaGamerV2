<?php

namespace App\Livewire\Navigation;

use App\Filament\Navigation\SidebarNavigation;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;

class Sidebar extends \Filament\Livewire\Sidebar
{
    #[On('panel-inbox-refresh')]
    public function refreshNotices(): void {}

    public function render(): View
    {
        return view('filament.navigation.sidebar', [
            'navigationSections' => app(SidebarNavigation::class)->build(filament()->getNavigation()),
            'navigationSession' => hash_hmac('sha256', session()->getId(), (string) config('app.key')),
        ]);
    }
}
