<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_images', function (Blueprint $table) {
            $table->unsignedBigInteger('bytes')->default(0);
        });

        // Count images stored before sizes were recorded. A missing file stays at 0.
        $disk = Storage::disk('site-media');
        DB::table('site_images')
            ->join('sites', 'sites.id', '=', 'site_images.site_id')
            ->select('site_images.id', 'sites.user_id', 'site_images.site_id')
            ->orderBy('site_images.created_at')
            ->each(function (object $row) use ($disk): void {
                try {
                    $size = $disk->size("site-media/{$row->user_id}/{$row->site_id}/{$row->id}");
                } catch (Throwable) {
                    return;
                }
                DB::table('site_images')->where('id', $row->id)->update(['bytes' => $size]);
            });
    }

    public function down(): void
    {
        Schema::table('site_images', function (Blueprint $table) {
            $table->dropColumn('bytes');
        });
    }
};
