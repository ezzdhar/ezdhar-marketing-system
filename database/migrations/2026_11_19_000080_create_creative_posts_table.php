<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The link of the published post on each of the client's platforms. The Moderator must give
 * one per platform to confirm publishing, and the Lead checks them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('creative_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('creative_id')->constrained()->cascadeOnDelete();
            $table->foreignId('platform_id')->constrained()->cascadeOnDelete();
            $table->string('url', 500);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['creative_id', 'platform_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('creative_posts');
    }
};
