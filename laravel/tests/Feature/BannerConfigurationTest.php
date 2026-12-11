<?php

namespace Tests\Feature;

use App\Models\Banner;
use App\Models\BannerConfiguration;
use App\Models\BannerTemplate;
use App\Models\Font;
use App\Models\Instance;
use App\Models\Localization;
use App\Models\Template;
use App\Models\TwitchStreamer;
use App\Models\User;
use App\Support\BannerRenderScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BannerConfigurationTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected BannerTemplate $banner_template;

    protected function setUp(): void
    {
        parent::setUp();

        // Run the DatabaseSeeder
        $this->seed();

        $this->user = User::factory()->for(Localization::factory()->create())->create();
        $this->user->syncRoles('Banners Admin');

        $this->banner_template = BannerTemplate::factory()
            ->for(
                Banner::factory()->for(
                    Instance::factory()->create()
                )->create()
            )->for(
                Template::factory()->create()
            )->create();
    }

    /**
     * Test, that the user gets redirected to the login, when he is unauthenticated.
     */
    public function test_user_gets_redirected_to_login_when_unauthenticated(): void
    {
        $response = $this->get(route('banner.template.configuration.edit', ['banner_template_id' => $this->banner_template->id]));
        $response->assertStatus(302);
        $response->assertRedirect(route('login'));
    }

    /**
     * Test, that the user can access the page, when he is authenticated.
     */
    public function test_page_gets_displayed_when_authenticated(): void
    {
        $response = $this->actingAs($this->user)->get(route('banner.template.configuration.edit', ['banner_template_id' => $this->banner_template->id]));
        $response->assertStatus(200);
        $response->assertViewIs('banner.configuration');
        $response->assertViewHas('banner_template');
        $response->assertViewHas('fonts');
        $response->assertViewHas('render_scope_analysis', [
            'scope' => BannerRenderScope::SHARED,
            'variables' => [],
            'has_variables' => false,
        ]);
        $response->assertSee(__('views/banner/configuration.render_scope_shared_label'));
    }

    /**
     * Test that a missing grid preview is generated before the page is displayed.
     */
    public function test_page_generates_a_missing_grid_preview(): void
    {
        $template = $this->banner_template->template;
        $source_path = $template->file_path_original.'/'.$template->filename;
        $grid_path = $template->file_path_drawed_grid.'/'.$template->filename;
        $image = imagecreatetruecolor($template->width, $template->height);

        Storage::disk('public')->put($source_path, '');
        imagepng($image, Storage::disk('public')->path($source_path));
        imagedestroy($image);
        Storage::disk('public')->delete($grid_path);

        $response = $this->actingAs($this->user)->get(route('banner.template.configuration.edit', ['banner_template_id' => $this->banner_template->id]));

        $response->assertStatus(200);
        $response->assertViewHas('grid_template_path', $template->file_path_drawed_grid);
        $this->assertTrue(Storage::disk('public')->exists($grid_path));

        Storage::disk('public')->delete([$source_path, $grid_path]);
    }

    /**
     * Test that upserting a banner configuration requires to match the request rules.
     */
    public function test_upserting_a_banner_configuration_requires_to_match_the_request_rules(): void
    {
        $response = $this->actingAs($this->user)->patch(route('banner.template.configuration.upsert', ['banner_template_id' => $this->banner_template->id]), [
            'banner_template_id' => $this->banner_template->id,
            'configuration' => [
                'y_coordinate' => [$this->banner_template->template->height],
                'text' => [fake()->text(32)],
                'font_id' => [Font::factory()->create()->id],
                'font_size' => [fake()->numberBetween(1, $this->banner_template->template->height)],
                'font_angle' => [fake()->numberBetween(0, 360)],
                'font_color_in_hexadecimal' => [fake()->hexColor()],
            ],
        ]);
        $response->assertSessionHasErrors(['configuration.x_coordinate']);

        $response = $this->actingAs($this->user)->patch(route('banner.template.configuration.upsert', ['banner_template_id' => $this->banner_template->id]), [
            'banner_template_id' => $this->banner_template->id,
            'configuration' => [
                'x_coordinate' => [9999],
                'y_coordinate' => [$this->banner_template->template->height],
                'text' => [fake()->text(32)],
                'font_id' => [Font::factory()->create()->id],
                'font_size' => [fake()->numberBetween(1, $this->banner_template->template->height)],
                'font_angle' => [fake()->numberBetween(0, 360)],
                'font_color_in_hexadecimal' => [fake()->hexColor()],
            ],
        ]);
        $response->assertSessionHasErrors(['configuration.x_coordinate.0']);
    }

    /**
     * Test that a configuration belonging to another template cannot be reassigned.
     */
    public function test_upserting_rejects_a_configuration_from_another_banner_template(): void
    {
        $other_banner_template = BannerTemplate::factory()
            ->for(Banner::factory()->for(Instance::factory()->create())->create())
            ->for(Template::factory()->create())
            ->create();
        $foreign_configuration = BannerConfiguration::factory()
            ->for($other_banner_template)
            ->for(Font::factory()->create())
            ->create();

        $response = $this->actingAs($this->user)->patch(route('banner.template.configuration.upsert', ['banner_template_id' => $this->banner_template->id]), [
            'name' => 'Protected configuration',
            'configuration' => [
                'banner_configuration_id' => [$foreign_configuration->id],
                'x_coordinate' => [0],
                'y_coordinate' => [0],
                'text' => ['Example'],
                'font_id' => [Font::factory()->create()->id],
                'font_size' => [12],
                'font_angle' => [0],
                'font_color_in_hexadecimal' => ['#000000'],
            ],
        ]);

        $response->assertSessionHasErrors(['configuration.banner_configuration_id.0']);
        $this->assertSame($other_banner_template->id, $foreign_configuration->fresh()->banner_template_id);
    }

    /**
     * Test that an unknown Twitch streamer is rejected before it can be saved.
     */
    public function test_upserting_rejects_an_unknown_twitch_streamer(): void
    {
        $response = $this->actingAs($this->user)->patch(route('banner.template.configuration.upsert', ['banner_template_id' => $this->banner_template->id]), [
            'name' => 'Invalid streamer',
            'twitch_streamer_id' => TwitchStreamer::query()->max('id') + 1,
            'configuration' => [
                'x_coordinate' => [0],
                'y_coordinate' => [0],
                'text' => ['Example'],
                'font_id' => [Font::factory()->create()->id],
                'font_size' => [12],
                'font_angle' => [0],
                'font_color_in_hexadecimal' => ['#000000'],
            ],
        ]);

        $response->assertSessionHasErrors(['twitch_streamer_id']);
    }

    /**
     * Test that text cannot start outside the right edge of the template.
     */
    public function test_upserting_rejects_a_text_position_outside_the_template(): void
    {
        $response = $this->actingAs($this->user)->patch(route('banner.template.configuration.upsert', ['banner_template_id' => $this->banner_template->id]), [
            'name' => 'Outside template',
            'configuration' => [
                'x_coordinate' => [$this->banner_template->template->width],
                'y_coordinate' => [0],
                'text' => ['Example'],
                'font_id' => [Font::factory()->create()->id],
                'font_size' => [12],
                'font_angle' => [0],
                'font_color_in_hexadecimal' => ['#000000'],
            ],
        ]);

        $response->assertSessionHasErrors(['configuration.x_coordinate.0']);
    }

    /**
     * Test that upserting a banner configuration returns an error when the template could not be drawn.
     */
    public function test_upserting_a_banner_configuration_returns_an_error_when_the_template_could_not_be_drawn(): void
    {
        $response = $this->actingAs($this->user)->patch(route('banner.template.configuration.upsert', ['banner_template_id' => $this->banner_template->id]), [
            'banner_template_id' => $this->banner_template->id,
            'name' => fake()->name(),
            'configuration' => [
                'x_coordinate' => [$this->banner_template->template->width - 1],
                'y_coordinate' => [$this->banner_template->template->height],
                'text' => ['Welcome %CLIENT_NICKNAME%'],
                'font_id' => [Font::factory()->create()->id],
                'font_size' => [fake()->numberBetween(1, $this->banner_template->template->height)],
                'font_angle' => [fake()->numberBetween(0, 360)],
                'font_color_in_hexadecimal' => [fake()->hexColor()],
            ],
        ]);

        $response->assertRedirectToRoute('banner.template.configuration.edit', ['banner_template_id' => $this->banner_template->id]);
        $response->assertSessionHas('banner_template');
        $response->assertSessionHas('error');
        $this->assertDatabaseHas('banner_templates', [
            'id' => $this->banner_template->id,
            'render_scope' => BannerRenderScope::CLIENT,
        ]);
    }

    /**
     * Test that deleting a banner configuration returns an error when the updated template could not be drawn.
     */
    public function test_deleting_a_banner_configuration_returns_an_error_when_the_updated_template_could_not_be_drawn(): void
    {
        $banner_configuration = BannerConfiguration::factory()
            ->for($this->banner_template)
            ->for(Font::factory()->create())
            ->state(['text' => 'Welcome %CLIENT_NICKNAME%'])
            ->create();
        $this->banner_template->update(['render_scope' => BannerRenderScope::CLIENT]);

        $response = $this->actingAs($this->user)->get(route('banner.template.configuration.delete', ['banner_configuration_id' => $banner_configuration->id]));
        $response->assertRedirectToRoute('banner.template.configuration.edit', ['banner_template_id' => $this->banner_template->id]);
        $response->assertSessionHas('error');
        $this->assertDatabaseHas('banner_templates', [
            'id' => $this->banner_template->id,
            'render_scope' => BannerRenderScope::SHARED,
        ]);
    }
}
