<?php

namespace App\Services;

use App\Enums\CreativeStatus as S;
use App\Models\Content;
use App\Models\Creative;
use App\Models\CreativeEvent;
use App\Models\Design;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Every change to a creative goes through here, so the agreed rules hold whatever screen
 * triggers them, every transition is written to creative_events, and the right people
 * are notified.
 *
 * A creative is the day's post, made from a Content Creator's content and its Designer's
 * design once the Lead approved both (fromContent). Then:
 *
 *   awaiting_approval (the Lead's final look) → approved (Moderators' queue) → published
 *   awaiting_approval → needs_edits (reason required, back to the writer or the Designer the
 *     Lead picks) → their fix is approved → awaiting_approval again
 *   the Lead editing an approved creative sends it back to awaiting_approval (Moderators are told)
 *
 * Creatives made by Admins before contents decided the days ("legacy", no content) can still
 * be edited and approved by the Lead.
 */
class CreativeWorkflow
{
    /** Fields the Lead can touch up in the final look. */
    public const FIELDS = ['title', 'design_link', 'caption', 'tov', 'notes'];

    public const RETURN_TO = ['writer' => 'الكونتنت كرييتور', 'designer' => 'الديزاينر'];

    public function __construct(private Notifier $notifier, private DesignWorkflow $designs) {}

    // ---- Permissions -------------------------------------------------------

    public function canEdit(User $user, Creative $creative): bool
    {
        return $user->isLead() && ! $creative->client->isArchived()
            && $creative->status !== S::Published
            && ! ($creative->content_id && $creative->status === S::NeedsEdits);
    }

    /** Legacy drafts only: a content's creative goes away with the content. */
    public function canDelete(User $user, Creative $creative): bool
    {
        return $user->isLead() && $creative->status === S::Draft && $creative->content_id === null;
    }

    // ---- From a content ----------------------------------------------------

    /**
     * The content and its design are approved: make the day's creative (or refresh it after a
     * fix) and put it in front of the Lead for the final look.
     */
    public function fromContent(Content $content, Design $design, User $by): Creative
    {
        return DB::transaction(function () use ($content, $design, $by) {
            $data = [
                'title' => $content->title,
                'design_link' => $design->link,
                'caption' => $content->body,
                'tov' => $content->tov,
                'design_id' => $design->id,
                'slot_id' => $content->slot_id,
                'date' => $content->date->toDateString(),
            ];
            $creative = Creative::where('content_id', $content->id)->lockForUpdate()->first();

            if ($creative) {
                $from = $creative->status;
                $creative->fill($data + ['status' => S::AwaitingApproval, 'submitted_at' => now(), 'returned_to' => null, 'approved_at' => null, 'approved_by' => null])->save();
                $this->log($creative, $by, 'resubmitted', $from, S::AwaitingApproval, 'اتعدّل وجاهز للبصة الأخيرة');
            } else {
                $creative = Creative::create($data + [
                    'client_id' => $content->client_id,
                    'content_id' => $content->id,
                    'status' => S::AwaitingApproval,
                    'submitted_at' => now(),
                    'created_by' => $by->id,
                ]);
                $this->log($creative, $by, 'created', null, S::AwaitingApproval, 'من الكونتنت والديزاين بعد الموافقة');
                $this->designs->log($design, $by, 'used', '"'.$creative->title.'" يوم '.$creative->date->translatedFormat('j F'));
            }

            $others = $this->notifier->leads()->reject(fn (User $u) => $u->id === $by->id);
            $this->notifier->send($others, 'creative_submitted', '"'.$creative->title.'" ('.$content->client->name.') جاهز للبصة الأخيرة', route('approvals.index', ['creative' => $creative->id]));

            return $creative;
        });
    }

    // ---- Lead edits ----------------------------------------------------------

    /**
     * The Lead's touch-ups. An approved creative goes back to awaiting approval and leaves the
     * Moderators' queue.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Creative $creative, User $by, array $data, ?CarbonImmutable $date = null): Creative
    {
        return DB::transaction(function () use ($creative, $by, $data, $date) {
            $creative = $this->fresh($creative);
            $this->authorize($this->canEdit($by, $creative));

            $creative->fill($this->only($data));
            if ($creative->design_id && $creative->content_id === null) {
                $creative->design_link = $creative->design?->link ?? $creative->design_link;
            }
            if ($date && $creative->isExtra() && $creative->content_id === null) {
                $creative->date = $date->toDateString();
            }

            if (! $creative->isDirty()) {
                return $creative;
            }

            if ($creative->status === S::Approved) {
                $creative->fill(['status' => S::AwaitingApproval, 'submitted_at' => now(), 'approved_at' => null, 'approved_by' => null])->save();
                $this->log($creative, $by, 'edited_after_approval', S::Approved, S::AwaitingApproval);

                $this->notifier->send(
                    $creative->client->moderators()->get(),
                    'creative_unapproved',
                    $by->name.' عدّل "'.$creative->title.'" ('.$creative->client->name.') بعد الموافقة، فاتشال من قايمة النشر لحد ما يتوافق عليه تاني.',
                    $this->url($creative),
                );
            } else {
                $creative->save();
                $this->log($creative, $by, 'updated', $creative->status, $creative->status);
            }

            return $creative;
        });
    }

    public function delete(Creative $creative, User $by): void
    {
        DB::transaction(function () use ($creative, $by) {
            $creative = $this->fresh($creative);
            $this->authorize($this->canDelete($by, $creative));
            $design = $creative->design;
            $creative->delete();
            if ($design) {
                $this->designs->log($design, $by, 'released', 'المسودة "'.$creative->title.'" اتمسحت');
            }
        });
    }

    // ---- Lead actions --------------------------------------------------------

    /**
     * The creative's version: the id of its latest history row. Every change writes one,
     * so a review screen can tell whether the Admin edited the creative while it was open.
     */
    public function version(Creative $creative): int
    {
        return (int) CreativeEvent::where('creative_id', $creative->id)->max('id');
    }

    /** @param  int|null  $seenVersion  version() when the Lead opened it; refuses if it changed since */
    public function approve(Creative $creative, User $by, ?int $seenVersion = null): Creative
    {
        $this->authorize($by->isLead());

        return DB::transaction(function () use ($creative, $by, $seenVersion) {
            $creative = $this->fresh($creative);
            // Legacy creatives (no content) may still be drafts or waiting for edits: the Lead finishes them.
            $creative->content_id ? $this->expect($creative, S::AwaitingApproval) : $this->expect($creative, S::Draft, S::AwaitingApproval, S::NeedsEdits);
            $this->expectVersion($creative, $seenVersion);
            if (blank($creative->design_link)) {
                throw ValidationException::withMessages(['design_link' => 'حط لينك الديزاين الأول، هو ده الكرييتف نفسه.']);
            }
            $from = $creative->status;

            $creative->fill(['status' => S::Approved, 'approved_at' => now(), 'approved_by' => $by->id, 'rejection_reason' => null])->save();
            $this->log($creative, $by, 'approved', $from, S::Approved);

            $this->notifier->send(
                $creative->client->moderators()->get(),
                'creative_approved',
                '"'.$creative->title.'" ('.$creative->client->name.') جاهز للنشر يوم '.$creative->date->translatedFormat('j F'),
                $this->url($creative),
            );
            $this->notifier->send($this->makers($creative), 'creative_approved', 'اتوافق على "'.$creative->title.'" ('.$creative->client->name.') وراح للنشر', $this->url($creative));

            return $creative;
        });
    }

    /**
     * Final look: send it back with a reason to the writer or the Designer ($returnTo). Their
     * fix, once the Lead approves it, brings the creative back to the final look. A legacy
     * creative (no content) just waits for the Lead's own edits.
     */
    public function reject(Creative $creative, User $by, string $reason, ?string $returnTo = null, ?int $seenVersion = null): Creative
    {
        $this->authorize($by->isLead());
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'اكتب سبب طلب التعديل.']);
        }

        return DB::transaction(function () use ($creative, $by, $reason, $returnTo, $seenVersion) {
            $creative = $this->fresh($creative);
            $this->expect($creative, S::AwaitingApproval, S::Approved);
            $this->expectVersion($creative, $seenVersion);

            $content = $creative->content;
            if ($content && ! array_key_exists((string) $returnTo, self::RETURN_TO)) {
                throw ValidationException::withMessages(['returnTo' => 'اختار يرجع لمين: الكونتنت كرييتور ولا الديزاينر.']);
            }
            if ($content && $returnTo === 'designer' && ! $creative->design) {
                throw ValidationException::withMessages(['returnTo' => 'الكرييتف ده مالوش ديزاين من ديزاينر.']);
            }
            $from = $creative->status;

            $creative->fill(['status' => S::NeedsEdits, 'rejection_reason' => $reason, 'returned_to' => $content ? $returnTo : null])->save();
            $this->log($creative, $by, 'rejected', $from, S::NeedsEdits, ($content ? 'رجع لـ'.self::RETURN_TO[$returnTo].': ' : '').$reason);

            if ($from === S::Approved) {
                $this->notifier->send($creative->client->moderators()->get(), 'creative_unapproved', '"'.$creative->title.'" ('.$creative->client->name.') اتشال من قايمة النشر لحد ما يتعدّل.', route('publishing.index'));
            }
            if ($content && $returnTo === 'designer') {
                $this->designs->sendBack($creative->design, $by, $reason, fromFinalLook: true);
            } elseif ($content) {
                app(ContentWorkflow::class)->sendBack($content, $by, $reason, fromFinalLook: true);
            }

            return $creative;
        });
    }

    // ---- Moderator actions -------------------------------------------------

    /** The client's active Moderators publish its approved creatives. */
    public function canPublish(User $user, Creative $creative): bool
    {
        return $creative->status === S::Approved
            && ! $creative->client->isArchived()
            && $creative->client->hasMember($user, \App\Enums\Role::Moderator);
    }

    /**
     * Approved → published, on all of the client's platforms at once. The Moderator gives the
     * link of the post on every one of the client's platforms; the Lead can check them.
     *
     * @param  int|null  $seenVersion  version() when the Moderator opened it; refuses if it changed since
     * @param  array<int, string>  $postUrls  platform id => link of the published post
     */
    public function publish(Creative $creative, User $by, ?int $seenVersion = null, array $postUrls = []): Creative
    {
        return DB::transaction(function () use ($creative, $by, $seenVersion, $postUrls) {
            $creative = $this->fresh($creative);
            $this->expect($creative, S::Approved);
            $this->authorize($this->canPublish($by, $creative));
            $this->expectVersion($creative, $seenVersion);
            app(TaskQueue::class)->assertNext($by, 'publish:'.$creative->id);

            $platforms = $creative->client->platforms()->get();
            $urls = [];
            $errors = [];
            foreach ($platforms as $platform) {
                $url = trim((string) ($postUrls[$platform->id] ?? ''));
                if ($url === '' || ! filter_var($url, FILTER_VALIDATE_URL) || ! preg_match('#^https?://#i', $url)) {
                    $errors['postUrls.'.$platform->id] = 'حط لينك البوست على '.$platform->name.' (يبدأ بـ https://).';
                } else {
                    $urls[$platform->id] = mb_substr($url, 0, 500);
                }
            }
            if ($errors) {
                throw ValidationException::withMessages($errors);
            }

            $creative->fill(['status' => S::Published, 'published_at' => now(), 'published_by' => $by->id])->save();
            $creative->posts()->delete();
            foreach ($urls as $platformId => $url) {
                $creative->posts()->create(['platform_id' => $platformId, 'url' => $url, 'user_id' => $by->id]);
            }
            $this->log($creative, $by, 'published', S::Approved, S::Published, $platforms->map(fn ($p) => $p->name.': '.$urls[$p->id])->implode("\n") ?: null);

            $title = $by->name.' نشر "'.$creative->title.'" ('.$creative->client->name.')'.($urls ? '. لينكات البوست جوه الكرييتف.' : '');
            $recipients = $this->notifier->leads()->concat($this->makers($creative))->filter()->unique('id');
            $this->notifier->send($recipients, 'creative_published', $title, $this->url($creative));

            return $creative;
        });
    }

    /**
     * Lead only: undo "published". The creative goes back to approved, so it is in the
     * Moderators' queue again (and the Admin may edit it). Logged with an optional note.
     */
    public function unpublish(Creative $creative, User $by, ?string $note = null): Creative
    {
        $this->authorize($by->isLead());
        $note = trim((string) $note) ?: null;

        return DB::transaction(function () use ($creative, $by, $note) {
            $creative = $this->fresh($creative);
            $this->expect($creative, S::Published);

            $creative->fill(['status' => S::Approved, 'published_at' => null, 'published_by' => null])->save();
            $this->log($creative, $by, 'unpublished', S::Published, S::Approved, $note);

            $this->notifier->send(
                $creative->client->moderators()->get(),
                'creative_unpublished',
                'الـ Team Leader لغى نشر "'.$creative->title.'" ('.$creative->client->name.')، فرجع لقايمة النشر'.($note ? ': '.Str::limit($note, 140) : '.'),
                route('publishing.index', ['creative' => $creative->id]),
            );

            return $creative;
        });
    }

    // ---- Helpers -----------------------------------------------------------

    public function log(Creative $creative, ?User $by, string $type, ?S $from, ?S $to, ?string $note = null): void
    {
        CreativeEvent::create([
            'creative_id' => $creative->id,
            'user_id' => $by?->id,
            'type' => $type,
            'from_status' => $from,
            'to_status' => $to,
            'note' => $note,
        ]);
    }

    public function url(Creative $creative): string
    {
        return route('clients.show', ['client' => $creative->client_id, 'month' => $creative->date->format('Y-m'), 'creative' => $creative->id]);
    }





    /** The writer and the Designer of a content's creative, told when it is approved or published. */
    private function makers(Creative $creative)
    {
        $content = $creative->content;

        return collect([$content?->writer, $content?->designer ?? $creative->design?->designer])->filter()->unique('id')->values();
    }

    /** @param  array<string, mixed>  $data */
    private function only(array $data): array
    {
        $out = [];
        foreach (self::FIELDS as $key) {
            if (array_key_exists($key, $data)) {
                $value = is_string($data[$key]) ? trim($data[$key]) : $data[$key];
                $out[$key] = $value === '' ? null : $value;
            }
        }

        if (array_key_exists('title', $out) && $out['title'] === null) {
            throw ValidationException::withMessages(['title' => 'اكتب عنوان أو فكرة الكرييتف.']);
        }

        return $out;
    }

    private function fresh(Creative $creative): Creative
    {
        return Creative::with(['client', 'content.writer', 'content.designer', 'design.designer'])->lockForUpdate()->findOrFail($creative->id);
    }

    private function expect(Creative $creative, S ...$allowed): void
    {
        if (! $creative->hasStatus(...$allowed)) {
            throw ValidationException::withMessages(['status' => 'الكرييتف حالته اتغيرت ('.$creative->status->label().'). حدّث الصفحة.']);
        }
    }

    private function expectVersion(Creative $creative, ?int $seenVersion): void
    {
        if ($seenVersion !== null && $this->version($creative) !== $seenVersion) {
            throw ValidationException::withMessages(['status' => 'الكرييتف اتعدّل وانت بتراجعه. راجع النسخة الجديدة الأول.']);
        }
    }

    private function authorize(bool $allowed): void
    {
        abort_unless($allowed, 403);
    }
}
