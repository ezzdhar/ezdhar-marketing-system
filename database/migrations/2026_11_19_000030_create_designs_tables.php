<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Designers have a specialty (graphic / video) shown under their name. Same role and permissions.
        Schema::table('users', function (Blueprint $table) {
            $table->string('specialty', 20)->nullable()->after('role');
        });

        // A design a Designer uploaded for a brand, not tied to a day. The Lead approves it,
        // then an Admin uses it in one creative (creatives.design_id) and picks the day.
        Schema::create('designs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('designer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 20); // graphic | video
            $table->string('title', 150);
            $table->string('link', 500);
            $table->text('notes')->nullable();
            $table->string('status', 30)->default('awaiting_approval');
            $table->text('rejection_reason')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['client_id', 'status']);
            $table->index(['designer_id', 'status']);
        });

        Schema::create('design_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('design_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 40);
            $table->text('note')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['design_id', 'id']);
        });

        Schema::table('creatives', function (Blueprint $table) {
            $table->foreignId('design_id')->nullable()->unique()->after('slot_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('creatives', function (Blueprint $table) {
            $table->dropConstrainedForeignId('design_id');
        });
        Schema::dropIfExists('design_events');
        Schema::dropIfExists('designs');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('specialty');
        });
    }
};
