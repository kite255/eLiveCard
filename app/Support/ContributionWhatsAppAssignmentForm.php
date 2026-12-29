<?php

namespace App\Support;

use App\Models\ContributionCampaign;
use App\Services\ContributionWhatsAppTemplateRegistry as Registry;
use Illuminate\Validation\ValidationException;

class ContributionWhatsAppAssignmentForm
{
    public const DEFAULT = 'default';
    public const CUSTOM = 'custom';

    public static function selection(?ContributionCampaign $campaign): string
    {
        return empty($campaign?->whatsapp_template_overrides) ? self::DEFAULT : self::CUSTOM;
    }

    /**
     * The radio is form-only. Selecting default explicitly clears campaign overrides.
     * In custom mode an omitted field retains its old value (for example an
     * inactive language tab), while an explicitly cleared field inherits the default.
     */
    public static function prepare(array $data, ?ContributionCampaign $campaign = null): array
    {
        if (! array_key_exists('whatsapp_assignment_mode', $data)) {
            return $data;
        }
        $selection = $data['whatsapp_assignment_mode'];
        unset($data['whatsapp_assignment_mode']);
        if (! in_array($selection, [self::DEFAULT, self::CUSTOM], true)) {
            throw ValidationException::withMessages(['whatsapp_assignment_mode' => 'Choose a valid template selection.']);
        }
        if ($selection === self::DEFAULT) {
            $data['whatsapp_template_overrides'] = null;
            return $data;
        }

        $incoming = $data['whatsapp_template_overrides'] ?? [];
        if (! is_array($incoming)) {
            throw ValidationException::withMessages(['whatsapp_template_overrides' => 'Invalid template assignments.']);
        }
        $mode = $data['mode'] ?? $campaign?->mode;
        if ($mode === ContributionCampaign::MODE_PLEDGES) {
            unset($incoming['card']);
        } elseif ($mode === ContributionCampaign::MODE_CARDS) {
            $incoming = array_intersect_key($incoming, ['card' => true]);
        }
        // Never drop assignments to another language or mode because a field was
        // not included in the form submission. Model validation still checks IDs.
        $overrides = array_replace($campaign?->whatsapp_template_overrides ?? [], $incoming);
        $data['whatsapp_template_overrides'] = array_filter($overrides, fn ($id) => $id !== null && $id !== '') ?: null;
        return $data;
    }

    public static function showLegacyFallback(string $mode, ?string $selection, mixed $cardOverride): bool
    {
        return $mode !== ContributionCampaign::MODE_PLEDGES
            && ! \App\Services\WhatsAppPurposeRouter::enabled()
            && ! Registry::hasDefault('card')
            && ! ($selection === self::CUSTOM && filled($cardOverride));
    }
}
