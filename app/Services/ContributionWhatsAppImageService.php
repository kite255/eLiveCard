<?php

namespace App\Services;

use App\Models\ContributionCampaign;
use App\Models\ContributionRecipient;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ContributionWhatsAppImageService
{
    public function imageUrl(ContributionCampaign $campaign, ContributionRecipient $recipient): string
    {
        $disk = Storage::disk('public');
        $prefix = $campaign->event_id ? "events/{$campaign->event_id}" : 'contribution-campaigns';
        $cardPrefix = "{$prefix}/contribution-cards/{$campaign->id}/{$recipient->id}-";
        $generated = (string) $recipient->generated_card_path;
        if ($campaign->supportsCards() && $recipient->generation_status === ContributionRecipient::STATUS_GENERATED
            && str_starts_with($generated, $cardPrefix) && ! str_contains($generated, '..')
            && $this->validMedia($generated)) {
            return $this->httpsUrl($disk->url($generated));
        }

        $image = (string) $campaign->pledge_whatsapp_image;
        if ($image !== '') {
            if (! preg_match('#^contribution-campaigns/'.preg_quote((string) $campaign->id, '#').'/pledge-whatsapp/[A-Za-z0-9_-]+\.(?:jpg|jpeg|png)$#iD', $image)
                || ! $this->validMedia($image)) {
                $this->reject('Campaign WhatsApp image is missing or invalid. Upload a valid JPG or PNG up to 5 MB.');
            }
            return $this->httpsUrl($disk->url($image));
        }

        if ($campaign->supportsCards() && $generated !== '' && $recipient->generation_status === ContributionRecipient::STATUS_GENERATED) {
            $this->reject('Generated card is unavailable or exceeds the WhatsApp image size limit. Regenerate it or upload a campaign image.');
        }

        // Actual existing brand asset, not a fabricated logo or a private form URL.
        $logo = public_path('images/elive-card-logo.png');
        if (! is_file($logo) || filesize($logo) > 5 * 1024 * 1024) {
            $this->reject('The eLive Card logo is unavailable. Upload a campaign WhatsApp image.');
        }
        return $this->httpsUrl(asset('images/elive-card-logo.png'));
    }

    private function validMedia(string $path): bool
    {
        $disk = Storage::disk('public');
        return $disk->exists($path) && $disk->size($path) > 0 && $disk->size($path) <= 5 * 1024 * 1024
            && in_array($disk->mimeType($path), ['image/jpeg', 'image/png'], true);
    }

    private function httpsUrl(string $path): string
    {
        $url = str_starts_with($path, '/') ? url($path) : $path;
        if (parse_url($url, PHP_URL_SCHEME) !== 'https' || blank(parse_url($url, PHP_URL_HOST))) {
            $this->reject('WhatsApp requires a publicly accessible HTTPS image URL.');
        }
        return $url;
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['kind' => $message]);
    }
}
