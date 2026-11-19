<?php

namespace App\Services;

use App\Enums\CreativeStatus as S;
use App\Enums\DesignStatus;
use App\Models\Client;
use App\Models\Creative;
use App\Models\CreativeEvent;
use App\Models\Design;
use App\Models\Slot;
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
 *   draft → awaiting_approval → approved → published
 *   awaiting_approval → needs_edits (reason required) → awaiting_approval
 *   editing an approved creative sends it back to awaiting_approval (Moderators are told)
 *   only drafts can be deleted; published creatives are read-only
 *
 * A creative may use a Designer's approved design (design_id): its design link then comes
 * from the design, and each design is used by one creative only.
 */
class CreativeWorkflow
{
    /** Fields the Admin fills in. */
    public const FIELDS = ['title', 'design_link', 'caption', 'tov', 'notes'];

    public function __construct(private Notifier $notifier, private DesignWorkflow $designs) {}

    // ---- Permissions -------------------------------------------------------

    public function canCreate(User $user, Client $client): bool
    {
        return ! $client->isArchived() && $client->hasAdmin($user);
    }

    public function canEdit(User $user, Creative $creative): bool
    {
        return $creative->status !== S::Published && $this->canCreate($user, $creative->client);
    }

    public function canDelete(User $user, Creative $creative): bool
    {
        return $creative->status === S::Draft && $this->canCreate($user, $creative->client);
    }

    // ---- Admin actions -----------------------------------------------------

    /**
     * New creative: on a plan slot, or an extra on $date when $slot is null.
     *
     * @param  array<string, mixed>  $data  FIELDS, plus design_id to use a Designer's design
     */
    public function create(Client $client, User $by, array $data, ?Slot $slot = null, ?CarbonImmutable $date = null): Creative
    {
        $this->authorize($this->canCreate($by, $client));

        if ($slot) {
            abort_unless($slot->client_id === $client->id, 404);
        } elseif (! $date) {
            throw ValidationException::withMessages(['date' => 'حدد يوم الكرييتف.']);
        }
        $designId = $data['design_id'] ?? null;
        $data = $this->only($data);
        if (! isset($data['title'])) {
            throw ValidationException::withMessages(['title' => 'اكتب عنوان أو فكرة الكرييتف.']);
        }

        return DB::transaction(function () use ($client, $by, $data, $slot, $date, $designId) {
            if ($slot && Creative::where('slot_id', $slot->id)->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['title' => 'اليوم ده عليه كرييتف بالفعل. افتحه وعدّل عليه.']);
            }

            $design = $designId ? $this->lockDesign($client, (int) $designId) : null;
            if ($design) {
                $data['design_link'] = $design->link;
                // A design made for a Content Creator's text brings that text as the caption.
                $data['caption'] ??= $design->content?->body;
            }

            $creative = Creative::create($data + [
                'design_id' => $design?->id,
                'client_id' => $client->id,
                'slot_id' => $slot?->id,
                'date' => ($slot?->date ?? $date)->toDateString(),
                'status' => S::Draft,
                'admin_id' => $by->id,
                'created_by' => $by->id,
            ]);
            $this->log($creative, $by, 'created', null, S::Draft);
            if ($design) {
                $this->designUsed($design, $creative, $by);
            }

            return $creative;
        });
    }

    /**
     * Save the Admin's edits. An approved creative goes back to awaiting approval and
     * leaves the Moderators' queue.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Creative $creative, User $by, array $data, ?CarbonImmutable $date = null): Creative
    {
        return DB::transaction(function () use ($creative, $by, $data, $date) {
            $creative = $this->fresh($creative);
            $this->authorize($this->canEdit($by, $creative));

            $creative->fill($this->only($data));
            $released = null;
            $used = null;
            if (array_key_exists('design_id', $data)) {
                $newId = $data['design_id'] ? (int) $data['design_id'] : null;
                if ($newId !== $creative->design_id) {
                    $released = $creative->design;
                    $used = $newId ? $this->lockDesign($creative->client, $newId) : null;
                    $creative->design_id = $used?->id;
                }
            }
            if ($creative->design_id) {
                $creative->design_link = ($used ?? $creative->design)->link;
            }
            if ($date && $creative->isExtra()) {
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
                $this->notifyLeadSubmitted($creative, $by, again: true);
            } else {
                $creative->save();
                $this->log($creative, $by, 'updated', $creative->status, $creative->status);
            }

            if ($released) {
                $this->designs->log($released, $by, 'released', '"'.$creative->title.'"');
            }
            if ($used) {
                $this->designUsed($used, $creative, $by);
            }

            return $creative;
        });
    }

    /** Draft or needs-edits → awaiting approval. The design link is the creative itself, so it is required. */
    public function submit(Creative $creative, User $by): Creative
    {
        return DB::transaction(function () use ($creative, $by) {
            $creative = $this->fresh($creative);
            $this->authorize($this->canEdit($by, $creative));
            $this->expect($creative, S::Draft, S::NeedsEdits);

            if (blank($creative->design_link)) {
                throw ValidationException::withMessages(['design_link' => 'حط لينك الديزاين الأول، هو ده الكرييتف نفسه.']);
            }

            $from = $creative->status;
            $creative->fill(['status' => S::AwaitingApproval, 'submitted_at' => now()])->save();
            $this->log($creative, $by, $from === S::NeedsEdits ? 'resubmitted' : 'submitted', $from, S::AwaitingApproval);
            $this->notifyLeadSubmitted($creative, $by, again: $from === S::NeedsEdits);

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
            $this->expect($creative, S::AwaitingApproval);
            $this->expectVersion($creative, $seenVersion);

            $creative->fill(['status' => S::Approved, 'approved_at' => now(), 'approved_by' => $by->id, 'rejection_reason' => null])->save();
            $this->log($creative, $by, 'approved', S::AwaitingApproval, S::Approved);

            $this->notifier->send(
                $creative->client->moderators()->get(),
                'creative_approved',
                '"'.$creative->title.'" ('.$creative->client->name.') جاهز للنشر يوم '.$creative->date->translatedFormat('j F'),
                $this->url($creative),
            );
            if ($creative->admin) {
                $this->notifier->send($creative->admin, 'creative_approved', 'اتوافق على "'.$creative->title.'" ('.$creative->client->name.')', $this->url($creative));
            }

            return $creative;
        });
    }

    public function reject(Creative $creative, User $by, string $reason, ?int $seenVersion = null): Creative
    {
        $this->authorize($by->isLead());
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'اكتب سبب طلب التعديل.']);
        }

        return DB::transaction(function () use ($creative, $by, $reason, $seenVersion) {
            $creative = $this->fresh($creative);
            $this->expect($creative, S::AwaitingApproval);
            $this->expectVersion($creative, $seenVersion);

            $creative->fill(['status' => S::NeedsEdits, 'rejection_reason' => $reason])->save();
            $this->log($creative, $by, 'rejected', S::AwaitingApproval, S::NeedsEdits, $reason);

            if ($creative->admin) {
                $this->notifier->send($creative->admin, 'creative_rejected', '"'.$creative->title.'" ('.$creative->client->name.') محتاج تعديل: '.Str::limit($reason, 140), $this->url($creative));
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
            $recipients = $this->notifier->leads()->push($creative->admin)->filter()->unique('id');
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

    /** Approved designs of the client that no creative uses yet (plus $keep, the one this creative already uses). */
    public function availableDesigns(Client $client, ?int $keep = null)
    {
        return Design::where('client_id', $client->id)
            ->where(fn ($q) => $q->available()->when($keep, fn ($q) => $q->orWhere('id', $keep)))
            ->with(['designer:id,name', 'content:id,title,body'])
            ->latest('approved_at')->latest('id')
            ->get();
    }

    /** The design an Admin picked: the client's, approved, and not used by another creative. */
    private function lockDesign(Client $client, int $id): Design
    {
        $design = Design::where('client_id', $client->id)->lockForUpdate()->find($id);
        if (! $design || $design->status !== DesignStatus::Approved) {
            throw ValidationException::withMessages(['design_id' => 'الديزاين ده مش متاح. اختار ديزاين اتوافق عليه.']);
        }
        if (Creative::where('design_id', $design->id)->exists()) {
            throw ValidationException::withMessages(['design_id' => 'الديزاين ده اتستخدم في كرييتف تاني. اختار غيره.']);
        }

        return $design;
    }

    private function designUsed(Design $design, Creative $creative, User $by): void
    {
        $this->designs->log($design, $by, 'used', '"'.$creative->title.'" يوم '.$creative->date->translatedFormat('j F'));
        if ($design->designer && $design->designer_id !== $by->id) {
            $this->notifier->send(
                $design->designer,
                'design_used',
                $by->name.' استخدم "'.$design->title.'" ('.$creative->client->name.') في كرييتف يوم '.$creative->date->translatedFormat('l j F'),
                route('designs.index', ['tab' => 'used']),
            );
        }
    }

    private function notifyLeadSubmitted(Creative $creative, User $by, bool $again): void
    {
        $this->notifier->send(
            $this->notifier->leads(),
            'creative_submitted',
            $by->name.($again ? ' بعت تاني ' : ' بعت ').'"'.$creative->title.'" ('.$creative->client->name.') للموافقة',
            route('approvals.index', ['creative' => $creative->id]),
        );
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
        return Creative::with('client')->lockForUpdate()->findOrFail($creative->id);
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
