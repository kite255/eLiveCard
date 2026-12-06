<?php

namespace Tests\Feature;

use App\Models\CardType;
use App\Models\Event;
use App\Models\Invitee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PrivateInvitationRenderingTest extends TestCase
{
    use RefreshDatabase;

    private function makeInvitee(string $status = Event::STATUS_ACTIVE): Invitee
    {
        Storage::fake('public');

        $event = Event::query()->create([
            'user_id' => User::factory()->create()->id,
            'title' => 'Invitation Rendering Test',
            'event_type' => Event::TYPE_WEDDING,
            'status' => $status,
            'event_date' => now()->addDays(5)->toDateString(),
            'start_time' => '16:00',
            'end_time' => '20:00',
            'venue_name' => 'Test Hall',
            'show_wishes' => false,
            'show_photo_upload' => false,
            'show_hero_message' => false,
        ]);

        $type = CardType::query()->create([
            'event_id' => $event->id,
            'name' => 'Single',
            'allowed_people' => 1,
            'is_active' => true,
        ]);

        return Invitee::query()->create([
            'event_id' => $event->id,
            'card_type_id' => $type->id,
            'name' => 'SAMPLE GUEST',
            'phone' => '255700000010',
            'allowed_guests' => 1,
            'card_status' => Invitee::CARD_STATUS_ACTIVE,
        ]);
    }

    public function test_invitation_and_card_viewer_share_company_website_footer(): void
    {
        $this->withoutVite();
        $invitee = $this->makeInvitee();
        $path = 'events/'.$invitee->event_id.'/generated-cards/'.\Illuminate\Support\Str::slug($invitee->name).'-'.$invitee->serial_number.'.jpg';
        Storage::disk('public')->put($path, 'test card');
        foreach (['en', 'sw'] as $language) {
            $this->get(route('invitee.page', ['shortCode' => $invitee->short_code, 'lang' => $language]))
                ->assertOk()
                ->assertSee('eLive Company Limited')
                ->assertSee('data-company-website', false)
                ->assertSee($language === 'sw' ? 'Inaendeshwa na' : 'Powered by')
                ->assertSee($language === 'sw' ? 'Haki zote zimehifadhiwa.' : 'All rights reserved.')
                ->assertDontSee('>www.elive.co.tz</a>', false)
                ->assertSee('href="https://www.elive.co.tz"', false)
                ->assertSee('rel="noopener noreferrer"', false);
            $this->get(route('public.card.show', $invitee->serial_number).'?lang='.$language)
                ->assertOk()
                ->assertSee('eLive Company Limited')
                ->assertSee('href="https://www.elive.co.tz"', false)
                ->assertSee('data-company-website', false)
                ->assertSee($language === 'sw' ? 'Haki zote zimehifadhiwa.' : 'All rights reserved.');
        }
    }

    public function test_classic_gradient_is_rendered_as_single_layer_and_respects_toggle(): void
    {
        $this->withoutVite();
        $invitee = $this->makeInvitee();
        Storage::disk('public')->put('events/cover-images/gradient.jpg', 'test');
        $invitee->event->update(['hero_layout' => 'classic', 'cover_image' => 'events/cover-images/gradient.jpg', 'show_cover_gradient' => true, 'cover_gradient_opacity' => 94]);
        $url = route('invitee.page', ['shortCode' => $invitee->short_code, 'lang' => 'en']);
        $this->get($url)->assertOk()
            ->assertSee('class="classic-hero-gradient" data-classic-gradient', false)
            ->assertSee('rgba(12, 23, 44, 0.827) 100%', false);
        $invitee->event->update(['show_cover_gradient' => false]);
        $this->get($url)->assertOk()->assertDontSee('class="classic-hero-gradient" data-classic-gradient', false);
        $invitee->event->update(['hero_layout' => 'modern', 'show_cover_gradient' => true]);
        $this->get($url)->assertOk()->assertDontSee('class="classic-hero-gradient" data-classic-gradient', false);
    }

    public function test_selectable_hero_layouts_preserve_calendar_and_actions(): void
    {
        $this->withoutVite();
        $invitee = $this->makeInvitee();
        Storage::disk('public')->put('events/cover-images/layout.jpg', 'test');
        $url = route('invitee.page', ['shortCode' => $invitee->short_code, 'lang' => 'en']);
        foreach (['classic', 'modern', 'minimal'] as $layout) {
            $invitee->event->update(['hero_layout' => $layout, 'hero_text_alignment' => 'right', 'cover_image' => 'events/cover-images/layout.jpg']);
            $this->get($url)->assertOk()
                ->assertSee('data-hero-layout="'.$layout.'"', false)
                ->assertSee('data-hero-alignment="right"', false)
                ->assertSee('id="event-hero-cover"', false)
                ->assertSeeInOrder(['id="event-hero"', 'id="event-hero-actions"', 'id="calendar-open"', 'id="invitation"'], false);
        }
        $invitee->event->update(['hero_layout' => 'classic', 'show_cover_image' => false]);
        $this->get($url)->assertOk()->assertDontSee('id="event-hero-cover"', false)->assertSee('Invitation Rendering Test');
    }

    public function test_card_viewer_renders_localized_controls_and_protected_download(): void
    {
        $this->withoutVite();
        $invitee = $this->makeInvitee();
        $path = 'events/'.$invitee->event_id.'/generated-cards/'.\Illuminate\Support\Str::slug($invitee->name).'-'.$invitee->serial_number.'.jpg';
        Storage::disk('public')->put($path, 'test card');
        $url = route('public.card.show', $invitee->serial_number);
        $response = $this->get($url)->assertOk()
            ->assertSee('Invitation Rendering Test')
            ->assertSee('Sample Guest')
            ->assertSee('Save card')
            ->assertSee('id="card-viewer"', false)
            ->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->get($url.'?lang=sw')->assertOk()->assertSee('Pakua kadi')->assertSee('Rudi kwenye mwaliko');
        $this->get(route('public.card.download', $invitee->serial_number))->assertOk();
        $invitee->update(['card_status' => Invitee::CARD_STATUS_BLOCKED]);
        $this->get($url)->assertForbidden();
        $this->get(route('public.card.download', $invitee->serial_number))->assertForbidden();
    }

    public function test_private_invitation_heading_and_primary_actions_are_compact_and_localized(): void
    {
        $this->withoutVite();
        $invitee = $this->makeInvitee();
        $path = 'events/'.$invitee->event_id.'/generated-cards/'.\Illuminate\Support\Str::slug($invitee->name).'-'.$invitee->serial_number.'.jpg';
        Storage::disk('public')->put($path, 'test card');
        $template = \App\Models\CardTemplate::query()->create([
            'event_id' => $invitee->event_id,
            'name' => 'Test template',
            'template_image' => 'events/'.$invitee->event_id.'/templates/test.jpg',
            'status' => \App\Models\CardTemplate::STATUS_ACTIVE,
        ]);
        $invitee->generatedCards()->create([
            'event_id' => $invitee->event_id,
            'card_template_id' => $template->id,
            'file_path' => $path,
            'status' => \App\Models\GeneratedCard::STATUS_GENERATED,
            'generated_at' => now(),
        ]);
        $url = route('invitee.page', ['shortCode' => $invitee->short_code]);
        $this->get($url.'?lang=en')->assertOk()
            ->assertSeeInOrder(['data-invitation-heading', 'Your Invitation:', 'Sample Guest', 'id="primary-actions"', 'View Card', 'Save Card'], false)
            ->assertSee('width:48px;height:48px;border-radius:12px;background:#EFF3F9;color:#213B73', false)
            ->assertSee('width="22" height="22"', false);
        $this->get($url.'?lang=sw')->assertOk()
            ->assertSeeInOrder(['data-invitation-heading', 'Mwaliko Wako:', 'Sample Guest'], false);
    }

    public function test_action_groups_keep_calendar_and_hide_unavailable_engagement(): void
    {
        $this->withoutVite();
        $invitee = $this->makeInvitee();
        $this->get(route('invitee.page', ['shortCode' => $invitee->short_code, 'lang' => 'en']))
            ->assertOk()
            ->assertSee('id="primary-actions"', false)
            ->assertSeeInOrder(['id="event-hero-actions"', 'id="calendar-open"', 'id="invitation"', 'id="primary-actions"'], false)
            ->assertDontSee('id="event-detail-actions"', false)
            ->assertSee('Your card is being prepared.')
            ->assertDontSee('id="engagement-actions"', false);
    }

    public function test_configured_program_appears_only_when_enabled(): void
    {
        $this->withoutVite();
        $invitee = $this->makeInvitee();
        $invitee->event->update(['program' => "Guest reception\nWedding ceremony", 'show_program' => true]);
        $url = route('invitee.page', ['shortCode' => $invitee->short_code, 'lang' => 'en', 'section' => 'program']);
        $this->get($url)->assertOk()
            ->assertSee('id="event-detail-actions"', false)
            ->assertSee('id="program"', false)
            ->assertSee('Wedding ceremony');
        $invitee->event->update(['show_program' => false]);
        $this->get($url)->assertOk()
            ->assertDontSee('id="event-detail-actions"', false)
            ->assertDontSee('id="program"', false)
            ->assertDontSee('Wedding ceremony');
    }

    public function test_localized_invitation_titles_and_contained_cover_blending(): void
    {
        $this->withoutVite();
        $invitee = $this->makeInvitee();
        Storage::disk('public')->put('events/cover-images/blend.jpg', 'test');
        $invitee->event->update([
            'invitation_title_en' => 'The Wedding of A and B',
            'invitation_title_sw' => 'Harusi ya A na B',
            'hero_layout' => 'classic',
            'cover_image' => 'events/cover-images/blend.jpg',
            'cover_image_fit' => 'contain',
            'show_cover_gradient' => true,
        ]);
        $url = route('invitee.page', ['shortCode' => $invitee->short_code]);
        $this->get($url.'?lang=en')->assertOk()
            ->assertSee('The Wedding of A and B')
            ->assertSee('class="hero-blend-backdrop"', false)
            ->assertSee('class="classic-hero-gradient" data-classic-gradient', false);
        $this->get($url.'?lang=sw')->assertOk()->assertSee('Harusi ya A na B');
        $invitee->event->update(['cover_image_fit' => 'original', 'invitation_title_sw' => null]);
        $this->get($url.'?lang=sw')->assertOk()
            ->assertSee('Invitation Rendering Test')
            ->assertDontSee('class="hero-blend-backdrop"', false);
    }

    public function test_optional_action_group_uses_single_row_only_when_one_feature_exists(): void
    {
        $this->withoutVite();
        $invitee = $this->makeInvitee();
        $invitee->event->update(['dress_code' => 'Formal attire']);
        $url = route('invitee.page', ['shortCode' => $invitee->short_code, 'lang' => 'en']);
        $this->get($url)->assertOk()
            ->assertSee('id="event-detail-actions"', false)
            ->assertSee('data-action-layout="row"', false);
        $invitee->event->update(['program' => 'Arrival', 'show_program' => true]);
        $this->get($url)->assertOk()->assertDontSee('data-action-layout="row"', false);
    }

    public function test_card_viewer_returns_not_found_without_file(): void
    {
        $invitee = $this->makeInvitee();
        $this->get(route('public.card.show', $invitee->serial_number))->assertNotFound();
    }

    public function test_upcoming_invitation_renders_calendar_chooser_and_guest_details(): void
    {
        $this->withoutVite();
        $invitee = $this->makeInvitee();

        $this->get(route('invitee.page', ['shortCode' => $invitee->short_code, 'lang' => 'en']))
            ->assertOk()
            ->assertSee('Invitation Rendering Test')
            ->assertSee('Sample Guest')
            ->assertSee('Test Hall')
            ->assertSee('Add to calendar')
            ->assertSee('Choose your calendar')
            ->assertSee('calendar.google.com')
            ->assertSee('outlook.live.com')
            ->assertSee('Apple Calendar')
            ->assertSee('Other calendars')
            ->assertSee('data-calendar-provider="google"', false)
            ->assertSee('data-calendar-provider="apple"', false)
            ->assertSee('data-calendar-provider="outlook"', false)
            ->assertSee('data-calendar-provider="other"', false)
            ->assertDontSee('Apple Calendar / Samsung Calendar')
            ->assertDontSee('We look forward to celebrating with you.');
    }

    public function test_original_aspect_ratio_renders_with_and_without_gradient(): void
    {
        $this->withoutVite();
        $invitee = $this->makeInvitee();
        Storage::disk('public')->put('events/cover-images/original.jpg', 'test');
        $invitee->event->update([
            'cover_image' => 'events/cover-images/original.jpg',
            'cover_image_fit' => 'original',
            'show_cover_gradient' => true,
        ]);
        $url = route('invitee.page', ['shortCode' => $invitee->short_code, 'lang' => 'en']);
        $this->get($url)->assertOk()
            ->assertSee('class="hero-original-content"', false)
            ->assertSee('id="event-hero-cover"', false);

        $invitee->event->update(['show_cover_gradient' => false]);
        $this->get($url)->assertOk()
            ->assertSee('class="w-full h-auto"', false)
            ->assertDontSee('class="hero-original-content"', false);
    }

    public function test_hero_actions_are_outside_photo_and_wedding_heading_is_split(): void
    {
        $this->withoutVite();
        $invitee = $this->makeInvitee();
        $invitee->event->update(['title' => 'The Wedding of A and B']);
        $this->get(route('invitee.page', ['shortCode' => $invitee->short_code, 'lang' => 'en']))
            ->assertOk()
            ->assertSeeInOrder(['id="event-hero"', 'The Wedding of', 'A and B', '</section>', 'id="event-hero-actions"', 'id="calendar-open"'], false);
    }

    public function test_completed_invitation_renders_without_calendar_action(): void
    {
        $this->withoutVite();
        $invitee = $this->makeInvitee(Event::STATUS_COMPLETED);

        $this->get(route('invitee.page', ['shortCode' => $invitee->short_code, 'lang' => 'en']))
            ->assertOk()
            ->assertSee('Invitation Rendering Test')
            ->assertDontSee('id="calendar-open"', false)
            ->assertDontSee('id="calendar-options"', false);

        $this->get(route('invitee.calendar', $invitee->short_code))->assertNotFound();
    }

    public function test_calendar_download_requires_active_invitation(): void
    {
        $this->withoutVite();
        $invitee = $this->makeInvitee();
        $url = route('invitee.calendar', $invitee->short_code);

        $response = $this->get($url);
        $response->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="event.ics"')
            ->assertSee('BEGIN:VCALENDAR', false)
            ->assertSee('LOCATION:Test Hall', false)
            ->assertDontSee($invitee->short_code, false);

        $invitee->update(['card_status' => Invitee::CARD_STATUS_BLOCKED]);
        $this->get($url)->assertForbidden();
    }
    public function test_calendar_chooser_keeps_download_options_when_end_time_is_missing(): void
    {
        $this->withoutVite();
        $invitee = $this->makeInvitee();
        $invitee->event->update(['end_time' => null]);

        $this->get(route('invitee.page', ['shortCode' => $invitee->short_code, 'lang' => 'sw']))
            ->assertOk()
            ->assertSee('Ongeza kwenye kalenda')
            ->assertSee('Kalenda nyingine')
            ->assertSee('Apple Calendar')
            ->assertSee('data-calendar-provider="apple"', false)
            ->assertSee('data-calendar-provider="other"', false)
            ->assertDontSee('data-calendar-provider="google"', false)
            ->assertDontSee('data-calendar-provider="outlook"', false)
            ->assertSee('Muda wa kumalizika haujawekwa.');
    }
}
