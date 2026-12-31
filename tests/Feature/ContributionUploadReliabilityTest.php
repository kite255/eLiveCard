<?php

namespace Tests\Feature;

use App\Filament\Resources\ContributionCampaignResource\Pages\CreateContributionCampaign;
use App\Filament\Resources\ContributionCampaignResource\Pages\EditContributionCampaign;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ContributionUploadReliabilityTest extends TestCase
{
    public function test_signed_upload_with_no_files_is_rejected_instead_of_returning_empty_paths(): void
    {
        $url = URL::temporarySignedRoute('livewire.upload-file', now()->addMinutes(5));

        $this->postJson($url, [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('files');
    }

    public function test_signed_upload_with_empty_file_array_is_rejected(): void
    {
        $url = URL::temporarySignedRoute('livewire.upload-file', now()->addMinutes(5));

        $this->postJson($url, ['files' => []])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('files');
    }

    public function test_valid_signed_upload_still_returns_a_temporary_file_path(): void
    {
        Storage::fake('tmp-for-tests');
        $url = URL::temporarySignedRoute('livewire.upload-file', now()->addMinutes(5));

        $response = $this->post($url, [
            'files' => [UploadedFile::fake()->image('contribution.jpg', 800, 1000)],
        ], ['Accept' => 'application/json']);

        $response->assertOk()->assertJsonCount(1, 'paths');
        $path = $response->json('paths.0');
        $this->assertNotEmpty($path);
        Storage::disk('tmp-for-tests')->assertExists(FileUploadConfiguration::path($path));
    }

    public function test_unsigned_upload_is_still_rejected(): void
    {
        $this->postJson(route('livewire.upload-file'), [])
            ->assertUnauthorized();
    }

    public function test_empty_upload_completion_preserves_existing_campaign_image(): void
    {
        $page = new EditContributionCampaign();
        $page->data = ['pledge_whatsapp_image' => ['existing' => 'campaigns/existing.jpg']];

        try {
            $page->_finishUpload('data.pledge_whatsapp_image', [], false);
            $this->fail('An empty upload must produce a validation error.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('data.pledge_whatsapp_image', $exception->errors());
        }

        $this->assertSame(['existing' => 'campaigns/existing.jpg'], $page->data['pledge_whatsapp_image']);
    }

    public function test_empty_card_template_completion_on_create_is_a_validation_error(): void
    {
        $page = new CreateContributionCampaign();

        $this->expectException(ValidationException::class);
        $page->_finishUpload('data.template_image', [], false);
    }
}
