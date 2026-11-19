<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The Content Creator decides what goes out on which day:
 *
 *  - a content sits on a day: a plan day (slot_id) or an extra day (slot_id null);
 *  - it has its own TOV (not the client's) and any number of reference links;
 *  - the Lead can ask for one (status "requested", with a brief) for a writer and a Designer;
 *  - the Lead assigns each approved content to a Designer; the creative is made from the
 *    content + design (creatives.content_id), and a "final look" can send it back to
 *    the writer or the Designer (creatives.returned_to).
 *
 * The Admin role is gone: their assignments are dropped, and employees who were only Admins
 * are deactivated (their work stays, with them as author).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contents', function (Blueprint $table) {
            $table->date('date')->nullable()->after('type');
            $table->foreignId('slot_id')->nullable()->unique()->after('date')->constrained()->nullOnDelete();
            $table->text('tov')->nullable()->after('body');
            $table->json('references')->nullable()->after('tov');
            $table->text('brief')->nullable()->after('notes'); // the Lead's request
            $table->foreignId('requested_by')->nullable()->after('brief')->constrained('users')->nullOnDelete();
            $table->index(['client_id', 'date']);
            $table->index(['designer_id', 'status']);
        });

        Schema::table('creatives', function (Blueprint $table) {
            $table->foreignId('content_id')->nullable()->unique()->after('design_id')->constrained()->nullOnDelete();
            $table->string('returned_to', 20)->nullable()->after('rejection_reason'); // writer | designer
        });

        // Existing contents get a day: their creative's day if one used their design, otherwise
        // the day they were written (as an extra day).
        foreach (DB::table('contents')->whereNull('date')->get(['id', 'created_at']) as $content) {
            $creative = DB::table('creatives')
                ->join('designs', 'designs.id', '=', 'creatives.design_id')
                ->where('designs.content_id', $content->id)
                ->first(['creatives.id', 'creatives.date', 'creatives.slot_id']);
            $slotTaken = $creative?->slot_id && DB::table('contents')->where('slot_id', $creative->slot_id)->exists();
            DB::table('contents')->where('id', $content->id)->update([
                'date' => $creative ? substr((string) $creative->date, 0, 10) : substr((string) ($content->created_at ?? now()), 0, 10),
                'slot_id' => $creative && ! $slotTaken ? $creative->slot_id : null,
            ]);
            if ($creative) {
                DB::table('creatives')->where('id', $creative->id)->update(['content_id' => $content->id]);
            }
        }

        // No more Admins.
        DB::table('client_user')->where('role', 'admin')->delete();
        $adminIds = DB::table('user_roles')->where('role', 'admin')->pluck('user_id');
        DB::table('user_roles')->where('role', 'admin')->delete();
        $roleless = DB::table('users')->whereIn('id', $adminIds)
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('user_roles')->whereColumn('user_roles.user_id', 'users.id'))
            ->pluck('id');
        DB::table('users')->whereIn('id', $roleless)->update(['active' => false]);
        if ($roleless->isNotEmpty() && Schema::hasTable('sessions')) {
            DB::table('sessions')->whereIn('user_id', $roleless)->delete();
        }
    }

    public function down(): void
    {
        Schema::table('creatives', function (Blueprint $table) {
            $table->dropUnique(['content_id']);
        });
        Schema::table('creatives', function (Blueprint $table) {
            $table->dropConstrainedForeignId('content_id');
            $table->dropColumn('returned_to');
        });
        Schema::table('contents', function (Blueprint $table) {
            $table->dropIndex(['client_id', 'date']);
            $table->dropIndex(['designer_id', 'status']);
            $table->dropUnique(['slot_id']);
        });
        Schema::table('contents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('slot_id');
            $table->dropConstrainedForeignId('requested_by');
            $table->dropColumn(['date', 'tov', 'references', 'brief']);
        });
    }
};
