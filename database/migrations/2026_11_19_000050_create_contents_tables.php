<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Written content (the text of a post) a Content Creator prepares for a brand. Once the
        // Lead approves it, a Designer of the chosen type (graphic / video) takes it, makes the
        // design for it, and the two are reviewed together as one design (designs.content_id).
        Schema::create('contents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('writer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 20); // graphic | video: who designs it
            $table->string('title', 150);
            $table->text('body');
            $table->text('notes')->nullable();
            $table->string('status', 30)->default('awaiting_approval');
            $table->text('rejection_reason')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('designer_id')->nullable()->constrained('users')->nullOnDelete(); // the Designer working on it
            $table->timestamp('claimed_at')->nullable();
            $table->timestamps();
            $table->index(['client_id', 'status']);
            $table->index(['writer_id', 'status']);
            $table->index(['status', 'type']);
        });

        Schema::create('content_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('content_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 40);
            $table->text('note')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['content_id', 'id']);
        });

        Schema::table('designs', function (Blueprint $table) {
            $table->foreignId('content_id')->nullable()->unique()->after('designer_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('designs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('content_id');
        });
        Schema::dropIfExists('content_events');
        Schema::dropIfExists('contents');
    }
};
