<?php

use App\Support\BannerRenderScope;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('banner_templates', function (Blueprint $table): void {
            $table->string('render_scope', 20)
                ->default(BannerRenderScope::SHARED)
                ->after('enabled');
        });

        $renderScope = new BannerRenderScope;

        DB::table('banner_templates')
            ->select('id')
            ->orderBy('id')
            ->chunkById(100, function ($bannerTemplates) use ($renderScope): void {
                foreach ($bannerTemplates as $bannerTemplate) {
                    $texts = DB::table('banner_configurations')
                        ->where('banner_template_id', $bannerTemplate->id)
                        ->pluck('text');

                    DB::table('banner_templates')
                        ->where('id', $bannerTemplate->id)
                        ->update(['render_scope' => $renderScope->determine($texts)]);
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('banner_templates', function (Blueprint $table): void {
            $table->dropColumn('render_scope');
        });
    }
};
