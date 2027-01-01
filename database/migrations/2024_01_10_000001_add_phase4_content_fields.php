<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('blog_posts', function (Blueprint $table) {
            $table->boolean('is_featured')->default(false)->after('status');
        });
        Schema::table('gallery_items', function (Blueprint $table) {
            $table->string('image_alt')->nullable()->after('after_image');
        });
    }

    public function down(): void
    {
        Schema::table('blog_posts', fn (Blueprint $table) => $table->dropColumn('is_featured'));
        Schema::table('gallery_items', fn (Blueprint $table) => $table->dropColumn('image_alt'));
    }
};
