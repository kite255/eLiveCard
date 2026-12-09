<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class BrandedErrorPagesTest extends TestCase
{
    public function test_error_pages_render_without_frontend_build_and_preserve_status_codes(): void
    {
        config(['app.debug' => false]);

        foreach ([400, 401, 403, 404, 405, 410, 413, 419, 422, 429, 500, 502, 503, 504] as $code) {
            Route::get('/_test/error/'.$code, fn () => abort($code, 'Internal diagnostic must stay private'));
            $this->get('/_test/error/'.$code)
                ->assertStatus($code)
                ->assertSee('eLive Card')
                ->assertSee('src="/images/elive-card-logo.png"', false)
                ->assertDontSee('class="mark"', false)
                ->assertSee('Error '.$code)
                ->assertDontSee('Internal diagnostic must stay private')
                ->assertDontSee('build/manifest.json');
        }
    }

    public function test_api_errors_remain_json(): void
    {
        config(['app.debug' => false]);
        Route::get('/_test/error-json', fn () => abort(403));
        $this->getJson('/_test/error-json')->assertForbidden()->assertJsonStructure(['message']);
    }
}
