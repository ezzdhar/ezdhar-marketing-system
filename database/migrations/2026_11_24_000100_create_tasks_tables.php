<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Task queues:
 *  - tasks: standalone tasks the Lead sends to any employee (not tied to the plan): title, text,
 *    optional client and due date. open → submitted (note / link) → done, or back to open with a reason.
 *  - task_orders: the Lead's order of each employee's queue (any item: a content to write or
 *    design, a creative to publish, a standalone task). Employees can only work on the first.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // who does it
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 150);
            $table->text('description');
            $table->date('due_date')->nullable();
            $table->string('status', 20)->default('open'); // open | submitted | done
            $table->text('submission_note')->nullable();
            $table->string('submission_link', 500)->nullable();
            $table->text('return_reason')->nullable(); // set when sent back; the task goes to the top
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('done_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status']);
            $table->index(['status', 'submitted_at']);
        });

        Schema::create('task_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 40);
            $table->text('note')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['task_id', 'id']);
        });

        Schema::create('task_orders', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('item', 40); // write:ID | design:ID | publish:ID | task:ID
            $table->unsignedInteger('position');
            $table->timestamp('updated_at')->nullable();
            $table->primary(['user_id', 'item']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('task_orders');
        Schema::dropIfExists('task_events');
        Schema::dropIfExists('tasks');
    }
};
