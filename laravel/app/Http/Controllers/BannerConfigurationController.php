<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Helpers\BannerVariableController;
use App\Http\Controllers\Helpers\DrawTextOnTemplateController;
use App\Http\Requests\BannerConfigurationDeleteRequest;
use App\Http\Requests\BannerConfigurationEditRequest;
use App\Http\Requests\BannerConfigurationUpsertRequest;
use App\Jobs\DrawGridSystemOnTemplate;
use App\Models\BannerConfiguration;
use App\Models\BannerTemplate;
use App\Models\Font;
use App\Models\TwitchApi;
use App\Models\TwitchStreamer;
use App\Support\BannerRenderScope;
use App\Support\BannerVariables;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Predis\PredisException;
use RedisException;
use Throwable;

class BannerConfigurationController extends Controller
{
    public function __construct(private readonly BannerRenderScope $renderScope)
    {
    }

    /**
     * Display the edit view.
     */
    public function edit(BannerConfigurationEditRequest $request): View|RedirectResponse
    {
        $banner_template = BannerTemplate::find($request->banner_template_id);
        $grid_template_path = $this->ensureGridPreview($banner_template);
        $banner_variable_helper = new BannerVariableController(null);

        return view('banner.configuration')->with([
            'banner_template' => $banner_template,
            'grid_template_path' => $grid_template_path,
            'fonts' => Font::all(),
            'instance' => $banner_template->banner->instance,
            'twitch_api' => TwitchApi::first(),
            'twitch_streamer' => TwitchStreamer::all(),
            'twitch_streamer_variables' => $banner_variable_helper->get_twitch_streamer_information_from_database($banner_template->twitch_streamer),
            'preview_variables' => $this->getPreviewVariables($banner_template, $request->ip()),
            'render_scope_analysis' => $this->renderScope->analyze($banner_template->configurations->pluck('text')),
        ]);
    }

    /**
     * Ensure that the configuration preview has a grid image available.
     *
     * @return string The directory containing the image to use for the grid preview.
     */
    private function ensureGridPreview(BannerTemplate $banner_template): string
    {
        $template = $banner_template->template;
        $grid_template_path = $template->file_path_drawed_grid.'/'.$template->filename;

        if (Storage::disk('public')->exists($grid_template_path)) {
            return $template->file_path_drawed_grid;
        }

        $original_template_path = $template->file_path_original.'/'.$template->filename;

        if (! Storage::disk('public')->exists($original_template_path)) {
            return $template->file_path_original;
        }

        try {
            DrawGridSystemOnTemplate::dispatchSync($template);
        } catch (Throwable $exception) {
            report($exception);
        }

        return Storage::disk('public')->exists($grid_template_path)
            ? $template->file_path_drawed_grid
            : $template->file_path_original;
    }

    /**
     * Get the same current values that are used for the server-rendered preview.
     *
     * @return array<string, mixed>
     */
    private function getPreviewVariables(BannerTemplate $banner_template, string $ipAddress): array
    {
        $variables = [];

        try {
            $variables = array_merge($variables, Redis::hgetall('instance_'.$banner_template->banner->instance->id.'_datetime'));
            $variables = array_merge($variables, Redis::hgetall('instance_'.$banner_template->banner->instance->id.'_servergrouplist'));
            $variables = array_merge($variables, Redis::hgetall('instance_'.$banner_template->banner->instance->id.'_virtualserver_info'));
        } catch (RedisException|PredisException) {
            // The editor remains usable when no cached TeamSpeak data is available.
        }

        $variableHelper = new BannerVariableController(null);

        $variables = BannerVariables::sanitize(array_merge(
            $variables,
            $variableHelper->get_client_specific_info_from_cache($banner_template->banner->instance, $ipAddress),
            $variableHelper->get_twitch_streamer_information_from_database($banner_template->twitch_streamer),
        ));

        return array_map(static fn (mixed $value): mixed => is_scalar($value) || is_null($value) ? $value : (string) $value, $variables);
    }

    /**
     * Return fresh values for the browser-based banner preview.
     */
    public function previewVariables(BannerConfigurationEditRequest $request): JsonResponse
    {
        $bannerTemplate = BannerTemplate::findOrFail($request->banner_template_id);

        return response()->json($this->getPreviewVariables($bannerTemplate, $request->ip()));
    }

    /**
     * Upserts the banner template configuration.
     */
    public function upsert(BannerConfigurationUpsertRequest $request): View|RedirectResponse
    {
        $banner_template = BannerTemplate::find($request->banner_template_id);
        $validatedConfiguration = $request->validated('configuration');
        $banner_template->name = $request->name;
        $banner_template->redirect_url = $request->redirect_url;
        $banner_template->enable_at = (is_null($request->enable_at)) ? null : Carbon::parse($request->enable_at, $request->header('X-Timezone'))->setTimezone(config('app.timezone'));
        $banner_template->disable_at = (is_null($request->disable_at)) ? null : Carbon::parse($request->disable_at, $request->header('X-Timezone'))->setTimezone(config('app.timezone'));
        $banner_template->time_based_enable_at = (is_null($request->time_based_enable_at)) ? null : Carbon::parse($request->time_based_enable_at, $request->header('X-Timezone'))->setTimezone(config('app.timezone'));
        $banner_template->time_based_disable_at = (is_null($request->time_based_disable_at)) ? null : Carbon::parse($request->time_based_disable_at, $request->header('X-Timezone'))->setTimezone(config('app.timezone'));
        $banner_template->twitch_streamer_id = (is_null($request->twitch_streamer_id)) ? null : $request->twitch_streamer_id;
        $banner_template->render_scope = $this->renderScope->determine($validatedConfiguration['text']);

        if (! $banner_template->save()) {
            return Redirect::route('banner.template.configuration.edit', ['banner_id' => $banner_template->banner_id, 'template_id' => $banner_template->template_id])
                ->withInput($request->all())
                ->with([
                    'banner_template' => $banner_template,
                    'error' => 'banner-template-redirect-url-error',
                    'message' => 'Failed to update the redirect URL for this banner template in the database. Please try again.',
                ]);
        }

        $banner_configurations = [];

        for ($i = 0; $i < count($validatedConfiguration['text']); $i++) {
            if (isset($configuration)) {
                unset($configuration);
            }

            $configuration['id'] = isset($validatedConfiguration['banner_configuration_id'][$i]) ? $validatedConfiguration['banner_configuration_id'][$i] : null;
            $configuration['banner_template_id'] = $request->validated('banner_template_id');
            $configuration['internal_field_label'] = $validatedConfiguration['internal_field_label'][$i] ?? null;
            $configuration['x_coordinate'] = $validatedConfiguration['x_coordinate'][$i];
            $configuration['text_alignment'] = $validatedConfiguration['text_alignment'][$i] ?? 'left';
            $configuration['y_coordinate'] = $validatedConfiguration['y_coordinate'][$i];
            $configuration['text'] = $validatedConfiguration['text'][$i];
            $configuration['font_id'] = $validatedConfiguration['font_id'][$i];
            $configuration['font_size'] = $validatedConfiguration['font_size'][$i];
            $configuration['font_angle'] = $validatedConfiguration['font_angle'][$i];
            $configuration['font_color_in_hexadecimal'] = $validatedConfiguration['font_color_in_hexadecimal'][$i];

            $banner_configurations[] = $configuration;
        }

        if (! BannerConfiguration::upsert($banner_configurations, ['id'], [
            'banner_template_id',
            'internal_field_label',
            'x_coordinate',
            'text_alignment',
            'y_coordinate',
            'text',
            'font_id',
            'font_size',
            'font_angle',
            'font_color_in_hexadecimal',
        ])) {
            return Redirect::route('banner.template.configuration.edit', ['banner_template_id' => $banner_template->id])
                ->withInput($request->all())
                ->with([
                    'banner_template' => $banner_template,
                    'error' => 'banner-template-upsert-error',
                    'message' => 'Failed to add or update the data set in the database. Please try again.',
                ]);
        }

        $draw_text_on_template_helper = new DrawTextOnTemplateController;

        try {
            $draw_text_on_template_helper->draw_text_to_image($banner_template, true, false, $request->ip());
        } catch (Exception $exception) {
            return Redirect::route('banner.template.configuration.edit', ['banner_template_id' => $banner_template->id])
                ->with([
                    'banner_template' => $banner_template,
                    'error' => 'banner-template-draw-text-to-image-error',
                    'message' => "Failed to draw the text to the template: $exception",
                ]);
        }

        return Redirect::route('banner.template.configuration.edit', ['banner_template_id' => $banner_template->id])
            ->with([
                'banner_template' => $banner_template,
                'success' => 'banner-template-upsert-success',
                'message' => 'Successfully added or updated the data set in the database.',
            ]);
    }

    /**
     * Deletes a single banner configuration.
     */
    public function delete(BannerConfigurationDeleteRequest $request): RedirectResponse
    {
        $banner_configuration = BannerConfiguration::find($request->banner_configuration_id);

        if (! $banner_configuration->delete()) {
            return Redirect::route('banners')->with([
                'error' => 'banner-configuration-delete-error',
                'message' => 'Failed to delete the banner configuration from the database. Please try again.',
            ]);
        }

        $banner_template = BannerTemplate::with('configurations')->findOrFail($banner_configuration->banner_template_id);
        $banner_template->render_scope = $this->renderScope->determine($banner_template->configurations->pluck('text'));
        $banner_template->save();

        $draw_text_on_template_helper = new DrawTextOnTemplateController;

        try {
            $draw_text_on_template_helper->draw_text_to_image($banner_template, true, false, $request->ip());
        } catch (Exception $exception) {
            return Redirect::route('banner.template.configuration.edit', ['banner_template_id' => $banner_template->id])
                ->with([
                    'banner_template' => $banner_template,
                    'error' => 'banner-template-draw-text-to-image-error',
                    'message' => "Failed to draw the text to the template: $exception",
                ]);
        }

        return Redirect::route('banner.template.configuration.edit', ['banner_template_id' => $banner_template->id])
            ->with([
                'banner_template' => $banner_template,
                'success' => 'banner-configuration-delete-successful',
                'message' => 'Successfully deleted the banner configuration.',
            ]);
    }
}
