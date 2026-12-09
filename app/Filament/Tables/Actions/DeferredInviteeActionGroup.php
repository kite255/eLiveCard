<?php

namespace App\Filament\Tables\Actions;

use Filament\Tables\Actions\ActionGroup;
use InvalidArgumentException;

/**
 * Invitee-specific action group extension.
 *
 * Existing Filament action registration, visibility,
 * authorization and execution remain intact.
 */
class DeferredInviteeActionGroup extends ActionGroup
{
    protected string $inviteeMenuKey = 'manage';

    public function inviteeMenuKey(string $key): static
    {
        if (! in_array($key, ['manage', 'advanced'], true)) {
            throw new InvalidArgumentException(
                'Invalid invitee action menu key.'
            );
        }

        $this->inviteeMenuKey = $key;

        return $this;
    }

    public function getInviteeMenuKey(): string
    {
        return $this->inviteeMenuKey;
    }

    protected string $originalTriggerView;

    public function deferInviteeMenu(string $key): static
    {
        $this->inviteeMenuKey($key);

        $this->originalTriggerView = $this->getView();

        return $this->view(
            'filament.tables.actions.deferred-invitee-group'
        );
    }

    public function getOriginalTriggerView(): string
    {
        return $this->originalTriggerView;
    }
}
