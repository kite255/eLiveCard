<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicHomepageRedesignTest extends TestCase
{
    use RefreshDatabase;

    public function test_homepage_has_compact_shared_navigation_and_product_preview(): void
    {
        $this->get(route('home'))->assertOk()
            ->assertSee('data-public-header', false)
            ->assertSee('data-public-footer', false)
            ->assertSee('data-home-hero', false)
            ->assertSee('Illustrative product preview')
            ->assertSee('Chat on WhatsApp')
            ->assertSee('Staff Login')
            ->assertSee('Privacy Policy')
            ->assertSee('Terms of Service')
            ->assertDontSee('hero-BG.gif', false)
            ->assertDontSee('data-home-recent-events', false);
        $this->get(route('contact'))->assertOk()->assertSee('data-public-header', false)->assertSee('data-public-footer', false)->assertDontSee('data-home-hero', false);
    }

    public function test_homepage_portfolio_only_shows_recent_public_completed_events(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-05 12:00:00', 'Africa/Dar_es_Salaam'));
        $user = User::factory()->create();
        $base = ['user_id'=>$user->id,'event_type'=>Event::TYPE_WEDDING,'event_date'=>'2026-12-01','start_time'=>'18:00','end_time'=>'23:00','status'=>Event::STATUS_COMPLETED,'is_public'=>true];
        foreach ([
            ['title'=>'Visible celebration'],
            ['title'=>'Private celebration','is_public'=>false],
            ['title'=>'Draft celebration','status'=>Event::STATUS_DRAFT],
            ['title'=>'Cancelled celebration','status'=>Event::STATUS_CANCELLED],
            ['title'=>'Future celebration','status'=>Event::STATUS_ACTIVE,'event_date'=>'2026-12-10'],
        ] as $attributes) Event::query()->create(array_merge($base,$attributes));
        $this->get(route('home'))->assertOk()
            ->assertSee('data-home-recent-events', false)
            ->assertSee('Visible celebration')
            ->assertDontSee('Private celebration')
            ->assertDontSee('Draft celebration')
            ->assertDontSee('Cancelled celebration')
            ->assertDontSee('Future celebration');
    }
}
