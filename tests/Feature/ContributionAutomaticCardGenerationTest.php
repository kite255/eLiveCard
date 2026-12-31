<?php

namespace Tests\Feature;

use App\Filament\Resources\ContributionCampaignResource\Pages\EditContributionCampaign;
use App\Filament\Resources\ContributionCampaignResource\RelationManagers\RecipientsRelationManager;
use App\Models\ContributionCampaign;
use App\Models\ContributionRecipient;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ContributionAutomaticCardGenerationTest extends TestCase
{
    use RefreshDatabase;

    private function campaign(string $mode, bool $withImage = true): ContributionCampaign
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('contributions'));

        Storage::fake('public');
        if ($withImage && $mode !== ContributionCampaign::MODE_PLEDGES) {
            $file = UploadedFile::fake()->image('card.jpg', 600, 800);
            Storage::disk('public')->put('templates/card.jpg', file_get_contents($file->getPathname()));
        }

        return ContributionCampaign::create([
            'created_by' => $admin->id, 'name' => 'Test contribution', 'mode' => $mode,
            'status' => ContributionCampaign::STATUS_ACTIVE,
            'template_image' => $mode === ContributionCampaign::MODE_PLEDGES ? null : 'templates/card.jpg',
            'include_member_name' => true, 'name_x_percent' => 10, 'name_y_percent' => 20,
            'name_width_percent' => 80, 'name_font_size' => 28, 'name_font_color' => '#213B73',
            'name_font_family' => 'Montserrat', 'name_font_weight' => 'bold', 'name_text_align' => 'center',
        ]);
    }

    private function register(ContributionCampaign $campaign): ContributionRecipient
    {
        Livewire::test(RecipientsRelationManager::class, [
            'ownerRecord' => $campaign, 'pageClass' => EditContributionCampaign::class,
        ])->callTableAction('create', data: ['name' => 'Test Member', 'phone' => '255754123456'])
            ->assertHasNoTableActionErrors();

        return $campaign->recipients()->sole();
    }

    public function test_registration_generates_card_immediately_in_card_and_full_modes(): void
    {
        foreach ([ContributionCampaign::MODE_CARDS, ContributionCampaign::MODE_FULL] as $mode) {
            $campaign = $this->campaign($mode);
            $record = $this->register($campaign);
            $this->assertSame(ContributionRecipient::STATUS_GENERATED, $record->generation_status);
            $this->assertNotNull($record->generated_at);
            Storage::disk('public')->assertExists($record->generated_card_path);
            $this->assertSame(ContributionRecipient::STATUS_PENDING, $record->send_status);
            $this->assertNull($record->sent_at);
            $this->assertFalse($record->messageSends()->exists());
        }
    }

    public function test_pledge_only_registration_does_not_generate_a_card(): void
    {
        $record = $this->register($this->campaign(ContributionCampaign::MODE_PLEDGES));
        $this->assertNull($record->generated_card_path);
        $this->assertNull($record->generated_at);
    }

    public function test_missing_template_keeps_contributor_and_records_card_failure(): void
    {
        $record = $this->register($this->campaign(ContributionCampaign::MODE_CARDS, false));
        $this->assertSame(ContributionRecipient::STATUS_FAILED, $record->generation_status);
        $this->assertNotEmpty($record->last_error);
        $this->assertNull($record->generated_card_path);
    }
}
