<div>
    <livewire:notificaciones.inbox-updates />
    @php
        use Filament\Support\Facades\FilamentView;
        use Filament\Support\Icons\Heroicon;
        use Filament\View\PanelsRenderHook;
    @endphp
    <aside
        id="fi-main-sidebar"
        class="fi-sidebar fi-main-sidebar pg-sidebar"
        x-data="{}"
        x-init="if (! Array.isArray($store.sidebar.collapsedGroups)) $store.sidebar.collapsedGroups = []"
        x-bind:class="{ 'fi-sidebar-open': $store.sidebar.isOpen }"
        x-on:keydown.escape.window="if (window.innerWidth < 1024) $store.sidebar.close()"
        x-cloak
        aria-label="Menú principal"
    >
        {{ FilamentView::renderHook(PanelsRenderHook::SIDEBAR_START) }}
        <header class="pg-sidebar-brand">
            {{ FilamentView::renderHook(PanelsRenderHook::SIDEBAR_LOGO_BEFORE) }}
            <a {{ \Filament\Support\generate_href_html(filament()->getHomeUrl()) }} aria-label="Planeta Gamer — Inicio">
                <x-filament-panels::logo />
            </a>
            {{ FilamentView::renderHook(PanelsRenderHook::SIDEBAR_LOGO_AFTER) }}
            <button type="button" class="pg-mobile-close" aria-label="Cerrar menú" x-on:click="$store.sidebar.close()">
                {{ \Filament\Support\generate_icon_html(Heroicon::OutlinedXMark) }}
            </button>
        </header>
        <nav
            class="fi-sidebar-nav pg-sidebar-nav"
            aria-label="Navegación del sistema"
            wire:key="pg-sidebar-navigation-{{ filament()->getId() }}-{{ auth()->id() }}-{{ $navigationSession }}"
            data-sidebar-scroll
            data-scroll-key="pg-sidebar-scroll:{{ filament()->getId() }}:{{ filament()->auth()->id() }}:{{ $navigationSession }}"
            x-data="{
                restoring: true,
                init() {
                    this.$nextTick(() => {
                        try {
                            const saved = Number(sessionStorage.getItem(this.$el.dataset.scrollKey));
                            if (Number.isFinite(saved) &amp;&amp; saved >= 0) {
                                this.$el.scrollTop = Math.min(saved, Math.max(0, this.$el.scrollHeight - this.$el.clientHeight));
                            }
                        } catch (error) {}
                        this.restoring = false;
                    });
                },
                remember() {
                    if (this.restoring) return;
                    try {
                        sessionStorage.setItem(this.$el.dataset.scrollKey, String(this.$el.scrollTop));
                    } catch (error) {}
                }
            }"
            x-on:scroll.debounce.150ms="remember()"
            x-on:click.capture="remember()"
            x-on:pagehide.window="remember()"
            x-on:livewire:navigating.document="remember()"
        >
            {{ FilamentView::renderHook(PanelsRenderHook::SIDEBAR_NAV_START) }}
            @foreach ($navigationSections as $section)
                <div class="pg-nav-heading" x-show="$store.sidebar.isOpen">{{ $section['label'] }}</div>
                @foreach ($section['children'] as $node)
                    @if (isset($node['item']))
                        @include('filament.navigation.item', ['item' => $node['item']])
                    @else
                        <section class="pg-nav-group" aria-label="{{ $node['label'] }}" data-nav-group="{{ $node['key'] }}">
                            <div x-show="$store.sidebar.isOpen">
                                @include('filament.navigation.branch', ['node' => $node, 'depth' => 0, 'variant' => 'expanded'])
                            </div>
                            <div x-show="!$store.sidebar.isOpen" x-cloak class="pg-compact-group">
                                <x-filament::dropdown placement="right-start" teleport>
                                    <x-slot name="trigger">
                                        <button type="button" @class(['pg-group-button', 'pg-active' => $node['active']]) aria-label="{{ $node['label'] }}"
                                            x-tooltip="{ content: @js($node['label']), placement: 'right', theme: $store.theme }">
                                            {{ \Filament\Support\generate_icon_html($node['icon']) }}
                                        </button>
                                    </x-slot>
                                    <div class="pg-nav-flyout">
                                        <div class="pg-flyout-heading">{{ $node['label'] }}</div>
                                        @foreach ($node['children'] as $child)
                                            @if (isset($child['item']))
                                                @include('filament.navigation.item', ['item' => $child['item']])
                                            @else
                                                @include('filament.navigation.branch', ['node' => $child, 'depth' => 1, 'variant' => 'compact'])
                                            @endif
                                        @endforeach
                                    </div>
                                </x-filament::dropdown>
                            </div>
                        </section>
                    @endif
                @endforeach
            @endforeach

            {{ FilamentView::renderHook(PanelsRenderHook::SIDEBAR_NAV_END) }}
        </nav>
        <footer class="pg-sidebar-footer">
            @if (filament()->auth()->check() && filament()->hasUserMenu())
                <x-filament-panels::user-menu />
            @endif
            {{ FilamentView::renderHook(PanelsRenderHook::SIDEBAR_FOOTER) }}
        </footer>
    </aside>
    <x-filament-actions::modals />
</div>
