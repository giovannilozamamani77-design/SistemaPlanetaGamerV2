<div
    class="pg-nav-branch"
    wire:key="pg-nav-{{ $variant }}-{{ auth()->id() }}-{{ $navigationSession }}-{{ $node['key'] }}"
    data-branch-key="pg-nav-branch:{{ filament()->getId() }}:{{ auth()->id() }}:{{ $navigationSession }}:{{ $node['key'] }}"
    data-active="{{ $node['active'] ? '1' : '0' }}"
    data-depth="{{ $depth }}"
    x-data="{
        open: false,
        storageKey: '',
        init() {
            this.storageKey = this.$el.dataset.branchKey;
            this.open = false;
            try {
                const saved = sessionStorage.getItem(this.storageKey);
                if (saved !== null) this.open = saved === 'open';
            } catch (error) {}
        },
        toggle() {
            this.open = !this.open;
            try { sessionStorage.setItem(this.storageKey, this.open ? 'open' : 'closed'); } catch (error) {}
        }
    }"
>
    <button
        type="button"
        @class(['pg-group-button', 'pg-active' => $node['active']])
        aria-controls="pg-branch-{{ $variant }}-{{ $node['key'] }}"
        aria-expanded="false"
        x-bind:aria-expanded="open"
        x-on:click="toggle()"
    >
        {{ \Filament\Support\generate_icon_html($node['icon']) }}
        <span class="pg-nav-label">{{ $node['label'] }}</span>
        <span class="pg-group-chevron" x-bind:class="{ 'pg-rotated': !open }">
            {{ \Filament\Support\generate_icon_html(\Filament\Support\Icons\Heroicon::OutlinedChevronUp) }}
        </span>
    </button>
    <div id="pg-branch-{{ $variant }}-{{ $node['key'] }}" class="pg-group-items" x-show="open" x-cloak>
        @foreach ($node['children'] as $child)
            @if (isset($child['item']))
                @include('filament.navigation.item', ['item' => $child['item']])
            @else
                @include('filament.navigation.branch', ['node' => $child, 'depth' => $depth + 1, 'variant' => $variant])
            @endif
        @endforeach
    </div>
</div>
