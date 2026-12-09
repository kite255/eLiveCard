@php
    $recordKey = (string) $group->getRecord()->getKey();
    $menuKey = $group->getInviteeMenuKey();
    $livewire = $group->getTable()->getLivewire();

    $loaded =
        $livewire->openedInviteeActionRecord === $recordKey
        && $livewire->openedInviteeActionGroup === $menuKey;

    $triggerComponent = match ($group->getOriginalTriggerView()) {
        \Filament\Actions\ActionGroup::BUTTON_VIEW => 'filament::button',
        \Filament\Actions\ActionGroup::LINK_VIEW => 'filament::link',
        default => 'filament::icon-button',
    };

    $menuId = $livewire->getId()
        . '.invitee-menu.' . $recordKey . '.' . $menuKey;
@endphp

<x-filament::dropdown
    :max-height="$group->getDropdownMaxHeight()"
    :offset="$group->getDropdownOffset()"
    :placement="$group->getDropdownPlacement() ?? 'bottom-start'"
    :width="$group->getDropdownWidth()"
    wire:key="{{ $menuId }}"
    teleport
>
    <x-slot name="trigger">
        <x-dynamic-component
            :component="$triggerComponent"
            :color="$group->getColor()"
            :icon="$group->getIcon()"
            :icon-size="$group->getIconSize()"
            :size="$group->getSize()"
            :tooltip="$group->getTooltip()"
            :label="$group->getLabel()"
            wire:click="openInviteeActionMenu('{{ $recordKey }}', '{{ $menuKey }}')"
            data-elive-menu-trigger="{{ $menuKey }}-{{ $recordKey }}"
        >
            @if ($triggerComponent !== 'filament::icon-button')
                {{ $group->getLabel() }}
            @endif
        </x-dynamic-component>
    </x-slot>

    @if ($loaded)
        <div data-elive-menu-content="{{ $menuKey }}-{{ $recordKey }}">
            <x-filament::dropdown.list>
                @foreach ($group->getActions() as $action)
                    @if ($action->isVisible())
                        {{ $action }}
                    @endif
                @endforeach
            </x-filament::dropdown.list>
        </div>
    @else
        <div
            class="px-3 py-3 text-sm text-gray-500"
            role="status"
        >
            Loading actions...
        </div>
    @endif
</x-filament::dropdown>
