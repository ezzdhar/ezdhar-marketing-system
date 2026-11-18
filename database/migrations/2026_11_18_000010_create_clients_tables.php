<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('field', 120)->nullable(); // المجال
            $table->string('brief_link', 500)->nullable();
            $table->string('strategy_link', 500)->nullable();
            $table->string('branding_link', 500)->nullable();
            $table->string('agreement_link', 500)->nullable();
            $table->text('default_tov')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('archived_at')->nullable()->index();
            $table->timestamps();
        });

        // Admins and Moderators assigned to a client.
        Schema::create('client_user', function (Blueprint $table) {
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['client_id', 'user_id']);
        });

        // Platforms the client works on, plus the Moderator's social-page check.
        Schema::create('client_platform', function (Blueprint $table) {
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('platform_id')->constrained()->restrictOnDelete();
            $table->string('page_url', 500)->nullable();
            $table->timestamp('ready_at')->nullable();
            $table->foreignId('ready_by')->nullable()->constrained('users')->nullOnDelete();
            $table->primary(['client_id', 'platform_id']);
        });

        // Versioned monthly plan. The plan in force for a month is the latest one whose
        // effective_month is on or before that month. start_day only applies to the
        // plan's first month (mid-month start); later months always start on day 1.
        Schema::create('client_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('monthly_count');
            $table->date('effective_month'); // always the 1st of a month
            $table->unsignedTinyInteger('start_day')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['client_id', 'effective_month']);
        });

        // Planned publishing days, generated lazily per month.
        Schema::create('slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_plan_id')->constrained()->cascadeOnDelete();
            $table->date('month');
            $table->date('date');
            $table->timestamps();
            $table->unique(['client_id', 'date']);
            $table->index(['client_id', 'month']);
        });

        Schema::create('user_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 40);
            $table->string('title', 200);
            $table->string('url', 500)->nullable();
            $table->string('dedupe_key', 120)->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'dedupe_key']);
            $table->index(['user_id', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_notifications');
        Schema::dropIfExists('slots');
        Schema::dropIfExists('client_plans');
        Schema::dropIfExists('client_platform');
        Schema::dropIfExists('client_user');
        Schema::dropIfExists('clients');
    }
};
