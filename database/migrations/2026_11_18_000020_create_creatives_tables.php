<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A plan creative fills one slot (slot_id set, date = slot date). An extra creative
        // (occasion / urgent ad) has no slot and can sit on any day.
        Schema::create('creatives', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('slot_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->date('date');
            $table->string('title', 150);
            $table->string('design_link', 500)->nullable();
            $table->text('caption')->nullable();
            $table->text('tov')->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 30)->default('draft');
            $table->text('rejection_reason')->nullable(); // latest "needs edits" reason
            $table->foreignId('admin_id')->nullable()->constrained('users')->nullOnDelete(); // responsible Admin
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['client_id', 'date']);
            $table->index(['status', 'date']);
            $table->index(['admin_id', 'status']);
        });

        // History: one row per transition or edit.
        Schema::create('creative_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('creative_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 40);
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30)->nullable();
            $table->text('note')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['creative_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('creative_events');
        Schema::dropIfExists('creatives');
    }
};
