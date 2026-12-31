<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\FileUploadController;

class ValidatedLivewireFileUploadController extends FileUploadController
{
    public function validateAndStore($files, $disk)
    {
        try {
            // An empty multipart body must not produce a successful paths: [] response.
            Validator::make(['files' => $files], [
                'files' => ['required', 'array', 'list', 'min:1'],
            ])->validate();

            return parent::validateAndStore($files, $disk);
        } catch (ValidationException $exception) {
            // Record only non-sensitive request metadata, never file names,
            // signed URLs, request bodies or authentication information.
            Log::warning('elive.livewire_upload_rejected', [
                'content_length' => (int) request()->server('CONTENT_LENGTH', 0),
                'file_count' => is_array($files) ? count($files) : 0,
                'has_file_array' => is_array($files),
            ]);

            throw $exception;
        }
    }
}
