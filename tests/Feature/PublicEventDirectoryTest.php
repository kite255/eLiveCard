<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicEventDirectoryTest extends TestCase
{
    use RefreshDatabase;

    private function event(array $attributes = []): Event
    {
        return Event::query()->create(array_merge([
            'user_id' => User::factory()->create()->id,
            'title' => 'Public celebration',
            'event_type' => Event::TYPE_WEDDING,
            'event_date' => '2026-12-06',
            'start_time' => '18:00',
            'end_time' => '23:00',
            'status' => Event::STATUS_ACTIVE,
            'is_public' => true,
        ], $attributes));
    }

    public function test_directory_filters_respect_public_visibility_and_overnight_lifecycle(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-05 01:00:00', 'Africa/Dar_es_Salaam'));
        $this->event(['title'=>'Overnight celebration','event_date'=>'2026-12-04','end_time'=>'02:00']);
        $this->event(['title'=>'Upcoming celebration']);
        $this->event(['title'=>'Finished celebration','event_date'=>'2026-12-04']);
        $private = $this->event(['title'=>'Hidden private celebration','is_public'=>false]);
        $draft = $this->event(['title'=>'Hidden draft celebration','status'=>Event::STATUS_DRAFT]);
        $cancelled = $this->event(['title'=>'Hidden cancelled celebration','status'=>Event::STATUS_CANCELLED]);
        $this->get(route('events.index', ['status'=>'active']))->assertOk()->assertSee('Overnight celebration')->assertDontSee('Finished celebration')->assertDontSee('Upcoming celebration');
        $this->get(route('events.index', ['status'=>'completed']))->assertOk()->assertSee('Finished celebration')->assertDontSee('Overnight celebration');
        $this->get(route('events.index', ['status'=>'upcoming','q'=>'Upcoming','type'=>Event::TYPE_WEDDING]))->assertOk()->assertSee('Upcoming celebration')->assertDontSee('Overnight celebration');
        $this->get(route('events.index'))->assertOk()->assertDontSee('Hidden private celebration')->assertDontSee('Hidden draft celebration')->assertDontSee('Hidden cancelled celebration')->assertDontSee('window.location.reload()');
        foreach ([$private,$draft,$cancelled] as $event) $this->get(route('events.show',$event))->assertNotFound();
    }

    public function test_directory_renders_uploaded_cover_with_configured_position_and_hides_disabled_cover(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-05 12:00:00', 'Africa/Dar_es_Salaam'));
        \Illuminate\Support\Facades\Storage::fake('public');
        $path = 'events/cover-images/public-event-test.jpg';
        \Illuminate\Support\Facades\Storage::disk('public')->put($path, 'test cover');
        $event = $this->event([
            'title' => 'Celebration with cover',
            'cover_image' => $path,
            'show_cover_image' => true,
            'cover_image_horizontal_position' => 'left',
            'cover_image_position' => 'top',
        ]);

        $url = $event->fresh()->cover_image_url;
        $this->assertNotNull($url);
        $this->get(route('events.index'))->assertOk()
            ->assertSee('Celebration with cover')
            ->assertSee('src="'.$url.'"', false)
            ->assertSee('object-position:left top', false)
            ->assertSee('loading="lazy"', false);
        $this->get(route('events.show', $event))->assertOk()
            ->assertSee('src="'.$url.'"', false);

        $event->update(['show_cover_image' => false]);
        $this->get(route('events.index'))->assertOk()
            ->assertSee('Celebration with cover')
            ->assertDontSee($url);
        $this->get(route('events.show', $event))->assertOk()
            ->assertDontSee($url);
    }

    public function test_public_details_require_explicit_permission_for_contact_program_and_welcome(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-05 12:00:00', 'Africa/Dar_es_Salaam'));
        $event = $this->event([
            'invitation_title_sw'=>'Sherehe ya mfano',
            'program'=>'Private program text',
            'welcome_message'=>'Private welcome text',
            'organizer_phone'=>'255712345678',
            'contact_person_phone'=>'255712345678',
        ]);
        $url = route('events.show',['event'=>$event,'lang'=>'sw']);
        $this->assertNull($event->fresh()->public_summary);
        $this->get(route('events.index'))->assertOk()->assertDontSee('Private welcome text')->assertDontSee('Private program text')->assertDontSee('255712345678');
        $this->get($url)->assertOk()->assertSee('Sherehe ya mfano')->assertSee('<html lang="sw">', false)->assertDontSee('Private program text')->assertDontSee('Private welcome text')->assertDontSee('255712345678');
        $event->update(['public_show_contact'=>true,'public_show_program'=>true,'public_show_welcome'=>true]);
        $this->get($url)->assertOk()->assertSee('Private program text')->assertSee('Private welcome text')->assertSee('255712345678');
        $this->assertSame('Private welcome text', $event->fresh()->public_summary);
        $this->get(route('events.index'))->assertOk()->assertSee('Private welcome text');
        $event->update(['public_show_welcome'=>false]);
        $this->get($url)->assertOk()->assertDontSee('Private welcome text');
        $this->get(route('events.index'))->assertOk()->assertDontSee('Private welcome text');
    }
    public function test_public_event_language_is_selected_in_navigation_and_remembered(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-05 12:00:00', 'Africa/Dar_es_Salaam'));
        $event = $this->event(['invitation_title_sw' => 'Sherehe ya mfano']);
        $this->get(route('events.index', ['lang' => 'sw', 'status' => 'upcoming']))
            ->assertOk()
            ->assertSessionHas('public_events_language', 'sw')
            ->assertSee('data-public-event-language-menu="mobile"', false)
            ->assertSee('data-public-event-language-menu="desktop"', false)
            ->assertSee('Kiswahili')
            ->assertSee('Sherehe ya mfano');
        $this->get(route('events.show', $event))->assertOk()->assertSee('Sherehe ya mfano')->assertSee('<html lang="sw">', false);
        $this->get(route('events.index', ['lang' => 'invalid']))->assertOk()->assertSessionHas('public_events_language', 'sw');
        $this->get(route('events.index', ['lang' => 'en']))->assertOk()->assertSessionHas('public_events_language', 'en')->assertSee('Explore Events');
    }
    public function test_overview_limits_sections_and_view_all_restores_full_pagination(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-05 12:00:00', 'Africa/Dar_es_Salaam'));
        for ($i = 1; $i <= 10; $i++) {
            $this->event(['title' => sprintf('Preview celebration %02d', $i)]);
        }
        $this->event(['title' => 'Completed single celebration', 'status' => Event::STATUS_COMPLETED, 'event_date' => '2026-12-01']);
        $this->get(route('events.index', ['upcoming_page' => 2]))
            ->assertOk()
            ->assertSee('data-event-layout="preview-scroll"', false)
            ->assertSee('data-view-all="upcoming"', false)
            ->assertSee('Preview celebration 01')
            ->assertSee('Preview celebration 06')
            ->assertDontSee('Preview celebration 07')
            ->assertSee('Completed single celebration')
            ->assertDontSee('data-view-all="completed"', false);
        $this->get(route('events.index', ['status' => 'upcoming']))
            ->assertOk()->assertSee('data-event-layout="grid"', false)
            ->assertDontSee('data-event-layout="preview-scroll"', false)
            ->assertSee('Preview celebration 09')->assertDontSee('Preview celebration 10');
        $this->get(route('events.index', ['status' => 'upcoming', 'upcoming_page' => 2]))
            ->assertOk()->assertSee('Preview celebration 10')->assertDontSee('Preview celebration 01');
        $this->get(route('events.index', ['q' => 'Preview celebration']))
            ->assertOk()->assertSee('Preview celebration 09')->assertDontSee('data-event-layout="preview-scroll"', false);
    }
    public function test_two_public_events_enable_mobile_carousel_but_filtered_results_do_not(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-05 12:00:00', 'Africa/Dar_es_Salaam'));
        $this->event(['title' => 'First carousel celebration']);
        $this->get(route('events.index'))->assertOk()
            ->assertDontSee('data-event-layout="preview-scroll"', false)
            ->assertDontSee('aria-controls="event-preview-upcoming"', false);
        $this->event(['title' => 'Second carousel celebration']);
        $this->get(route('events.index'))->assertOk()
            ->assertSee('data-event-layout="preview-scroll"', false)
            ->assertSee('aria-controls="event-preview-upcoming"', false)
            ->assertSee('Pause event scrolling')
            ->assertSee('flex: 0 0 82%;', false)
            ->assertSee('prefers-reduced-motion: reduce', false);
        $this->get(route('events.index', ['status' => 'upcoming']))->assertOk()
            ->assertDontSee('data-event-layout="preview-scroll"', false)
            ->assertDontSee('aria-controls="event-preview-upcoming"', false);
    }
}
