<?php

namespace App\Filament\Resources\ContributionCampaignResource\Pages\Concerns;

trait HandlesIncompleteUploads
{
    public function _finishUpload($name, $tmpPath, $isMultiple, $append = false)
    {
        if (! is_array($tmpPath) || $tmpPath === [] ||
            (! $isMultiple && (! isset($tmpPath[0]) || ! is_string($tmpPath[0]) || $tmpPath[0] === ''))) {
            // Use Livewire's normal upload-error event and validation response.
            // Do not replace the current form state or touch an existing file.
            $this->_uploadErrored($name, null, $isMultiple);

            return;
        }

        parent::_finishUpload($name, $tmpPath, $isMultiple, $append);
    }
}
