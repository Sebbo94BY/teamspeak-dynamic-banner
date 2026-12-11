<?php

namespace App\Models;

use App\Models\Concerns\TracksUpdatedBy;
use App\Support\BannerRenderScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BannerTemplate extends Model
{
    use HasFactory;
    use TracksUpdatedBy;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'banner_id',
        'template_id',
        'file_path_drawed_grid_text',
        'file_path_drawed_text',
        'redirect_url',
        'enable_at',
        'disable_at',
        'time_based_enable_at',
        'time_based_disable_at',
        'twitch_streamer_id',
        'enabled',
        'last_rendered_at',
        'render_scope',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'enable_at' => 'datetime',
            'disable_at' => 'datetime',
            'last_rendered_at' => 'datetime',
            'enabled' => 'boolean',
        ];
    }

    /**
     * Get the banner associated with the model.
     */
    public function banner(): BelongsTo
    {
        return $this->belongsTo(Banner::class);
    }

    /**
     * Get the template associated with the model.
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(Template::class);
    }

    /**
     * Get the Twitch streamer associated with the model.
     */
    public function twitch_streamer(): BelongsTo
    {
        return $this->belongsTo(TwitchStreamer::class);
    }

    /**
     * Get the template configurations for the banner.
     */
    public function configurations(): HasMany
    {
        return $this->hasMany(BannerConfiguration::class);
    }

    /**
     * Determine whether this template needs a separate render per client.
     */
    public function isClientSpecific(): bool
    {
        return $this->render_scope === BannerRenderScope::CLIENT;
    }
}
