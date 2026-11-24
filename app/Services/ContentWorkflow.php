<?php

namespace App\Services;

use App\Enums\ContentStatus as S;
use App\Enums\CreativeStatus;
use App\Enums\DesignStatus;
use App\Enums\Role;
use App\Enums\Specialty;
use App\Models\Client;
use App\Models\Content;
use App\Models\ContentEvent;
use App\Models\Creative;
use App\Models\Slot;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The Content Creator decides what goes out on which day of a brand:
 *
 *   writer writes on a plan day or an extra day → awaiting_approval
 *     → (Lead) approved + given to a Designer of its type → Designer uploads the design
 *       → (Lead) reviews text + design together → the day's creative (final look) → Moderator
 *     → (Lead) needs_edits, reason required → writer fixes → awaiting_approval
 *
 * The Lead can also ask for a content on a day (requested, with a brief) for a writer and a
 * Designer, and move a day's content to another day (swapping with what is there).
 * Every change writes a content_events row.
 */
class ContentWorkflow
{
    public const FIELDS = ['title', 'body', 'type', 'tov', 'references', 'notes'];

    public const MAX_REFERENCES = 10;

    public function __construct(private Notifier $notifier) {}

    // ---- Permissions -------------------------------------------------------

    public function canWrite(User $user, Client $client): bool
    {
        return ! $client->isArchived() && $client->hasMember($user, Role::ContentCreator);
    }

    public function canEdit(User $user, Content $content): bool
    {
        return $content->writer_id === $user->id
            && $content->hasStatus(S::Requested, S::AwaitingApproval, S::NeedsEdits)
            && $this->canWrite($user, $content->client);
    }

    /** Only what the writer started themselves, before it is approved; the Lead cancels requests. */
    public function canDelete(User $user, Content $content): bool
    {
        if ($user->isLead()) {
            return $content->status !== S::Approved;
        }

        return $this->canEdit($user, $content) && $content->status !== S::Requested;
    }

    /** The Designer the Lead gave it to. */
    public function canDesign(User $user, Content $content): bool
    {
        return $content->status === S::Approved
            && $content->designer_id === $user->id
            && ! $content->client->isArchived()
            && $content->client->hasMember($user, Role::Designer);
    }

    /** Designers of the brand who can make this type (graphic / video). */
    public function designersFor(Client $client, Specialty $type)
    {
        return $client->designers()->where('active', true)->orderBy('name')->get()
            ->filter(fn (User $u) => ($u->specialty ?? Specialty::Graphic) === $type)->values();
    }

    // ---- Writer --------------------------------------------------------------

    /**
     * A new content on a plan day ($slot) or an extra day ($date).
     *
     * @param  array<string, mixed>  $data  title, body, type (graphic|video), tov, references, notes
     */
    public function create(Client $client, User $by, array $data, ?Slot $slot = null, ?CarbonImmutable $date = null): Content
    {
        $this->authorize($this->canWrite($by, $client));
        $data = $this->only($data, required: true);

        return DB::transaction(function () use ($client, $by, $data, $slot, $date) {
            [$slotId, $day] = $this->placeOn($client, $slot, $date);

            $content = Content::create($data + [
                'client_id' => $client->id,
                'writer_id' => $by->id,
                'slot_id' => $slotId,
                'date' => $day->toDateString(),
                'status' => S::AwaitingApproval,
                'submitted_at' => now(),
            ]);
            $this->log($content, $by, 'submitted', $this->dayLabel($content));
            $this->notifyLeads($content, $by, again: false);

            return $content;
        });
    }

    /**
     * The writer's edits. A request or a text sent back for edits goes (back) to the Lead.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Content $content, User $by, array $data): Content
    {
        return DB::transaction(function () use ($content, $by, $data) {
            $content = $this->fresh($content);
            $this->authorize($this->canEdit($by, $content));
            app(TaskQueue::class)->assertNext($by, 'write:'.$content->id);

            $first = $content->status === S::Requested;
            $content->fill($this->only($data, required: $first));
            $resubmit = $content->hasStatus(S::NeedsEdits, S::Requested);
            if (! $content->isDirty() && ! $resubmit) {
                return $content;
            }

            if ($resubmit) {
                $content->fill(['status' => S::AwaitingApproval, 'submitted_at' => now()])->save();
                $this->log($content, $by, $first ? 'submitted' : 'resubmitted');
                $this->notifyLeads($content, $by, again: ! $first);
            } else {
                $content->save();
                $this->log($content, $by, 'updated');
            }

            return $content;
        });
    }

    public function delete(Content $content, User $by): void
    {
        DB::transaction(function () use ($content, $by) {
            $content = $this->fresh($content);
            $this->authorize($this->canDelete($by, $content));
            if ($content->design()->exists() || $content->creative()->exists()) {
                throw ValidationException::withMessages(['content' => 'الكونتنت ده عليه ديزاين أو كرييتف، مينفعش يتمسح.']);
            }
            if ($content->status === S::Requested && $content->writer && $content->writer_id !== $by->id) {
                $this->notifier->send($content->writer, 'content_request_cancelled', 'الـ Team Leader لغى طلب "'.$content->title.'" ('.$content->client->name.')', route('contents.index', ['client' => $content->client_id]));
            }
            $content->delete();
        });
    }

    // ---- Lead ----------------------------------------------------------------

    public function version(Content $content): int
    {
        return (int) ContentEvent::where('content_id', $content->id)->max('id');
    }

    /**
     * The Lead asks for a content on a day: a writer of the brand writes it, then it goes to
     * the Designer the Lead picked (or picks at approval).
     *
     * @param  array<string, mixed>  $data  title, brief, type, writer_id, designer_id (optional)
     */
    public function request(Client $client, User $by, array $data, ?Slot $slot = null, ?CarbonImmutable $date = null): Content
    {
        $this->authorize($by->isLead() && ! $client->isArchived());

        $title = trim((string) ($data['title'] ?? ''));
        $brief = trim((string) ($data['brief'] ?? ''));
        $type = $data['type'] instanceof Specialty ? $data['type'] : Specialty::tryFrom((string) ($data['type'] ?? ''));
        $writer = $client->contentCreators()->where('active', true)->find((int) ($data['writer_id'] ?? 0));
        $errors = array_filter([
            'title' => $title === '' ? 'اكتب عنوان للطلب.' : null,
            'brief' => $brief === '' ? 'اكتب المطلوب، عشان الكونتنت كرييتور يعرف يكتب إيه.' : null,
            'type' => $type ? null : 'اختار محتاج جرافيك ولا فيديو.',
            'writer_id' => $writer ? null : 'اختار الكونتنت كرييتور من فريق البراند.',
        ]);
        $designer = null;
        if ($type && ! empty($data['designer_id'])) {
            $designer = $this->designersFor($client, $type)->firstWhere('id', (int) $data['designer_id']);
            if (! $designer) {
                $errors['designer_id'] = 'اختار ديزاينر '.$type->label().' من فريق البراند.';
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(function () use ($client, $by, $title, $brief, $type, $writer, $designer, $slot, $date) {
            [$slotId, $day] = $this->placeOn($client, $slot, $date);

            $content = Content::create([
                'client_id' => $client->id,
                'writer_id' => $writer->id,
                'designer_id' => $designer?->id,
                'claimed_at' => $designer ? now() : null,
                'requested_by' => $by->id,
                'slot_id' => $slotId,
                'date' => $day->toDateString(),
                'type' => $type,
                'title' => mb_substr($title, 0, 150),
                'body' => '',
                'brief' => $brief,
                'status' => S::Requested,
            ]);
            $this->log($content, $by, 'requested', $brief);
            $this->notifier->send(
                $writer,
                'content_requested',
                $by->name.' طالب منك كونتنت "'.$content->title.'" لـ '.$client->name.' يوم '.$content->date->translatedFormat('l j F'),
                $this->url($content),
            );

            return $content;
        });
    }

    /**
     * Approve the text and give it to a Designer of its type. If the text came back from the
     * final look and its design is already approved, the creative goes straight to the final
     * look again.
     */
    public function approve(Content $content, User $by, ?int $designerId = null, ?int $seenVersion = null): Content
    {
        $this->authorize($by->isLead());

        return DB::transaction(function () use ($content, $by, $designerId, $seenVersion) {
            $content = $this->fresh($content);
            $this->expect($content, S::AwaitingApproval);
            $this->expectVersion($content, $seenVersion);

            $design = $content->design;
            $designer = $this->pickDesigner($content, $designerId ?? $content->designer_id, required: $design === null);
            $newDesigner = $designer && $designer->id !== $content->designer_id;

            $content->fill([
                'status' => S::Approved, 'approved_at' => now(), 'approved_by' => $by->id, 'rejection_reason' => null,
                'designer_id' => $design ? $content->designer_id : $designer?->id,
                'claimed_at' => $newDesigner && ! $design ? now() : $content->claimed_at,
            ])->save();
            $this->log($content, $by, 'approved', $designer && ! $design ? 'للديزاينر '.$designer->name : null);

            if ($content->writer) {
                $this->notifier->send($content->writer, 'content_approved', 'اتوافق على "'.$content->title.'" ('.$content->client->name.')'.($design ? '' : ' وراح للديزاينر'), $this->url($content));
            }

            if ($design && $design->status === DesignStatus::Approved) {
                app(CreativeWorkflow::class)->fromContent($content, $design, $by);
            } elseif ($designer && ! $design) {
                $this->notifyDesigner($content, $designer);
            }

            return $content;
        });
    }

    public function reject(Content $content, User $by, string $reason, ?int $seenVersion = null): Content
    {
        $this->authorize($by->isLead());
        $reason = $this->reason($reason);

        return DB::transaction(function () use ($content, $by, $reason, $seenVersion) {
            $content = $this->fresh($content);
            $this->expect($content, S::AwaitingApproval);
            $this->expectVersion($content, $seenVersion);

            $this->sendBack($content, $by, $reason);

            return $content;
        });
    }

    /** Back to the writer with a reason: from the Lead's review or from the final look. */
    public function sendBack(Content $content, User $by, string $reason, bool $fromFinalLook = false): void
    {
        $content->fill(['status' => S::NeedsEdits, 'rejection_reason' => $reason])->save();
        $this->log($content, $by, 'rejected', $reason);

        if ($content->writer) {
            $this->notifier->send(
                $content->writer,
                'content_rejected',
                '"'.$content->title.'" ('.$content->client->name.')'.($fromFinalLook ? ' رجعلك من البصة الأخيرة' : '').' محتاج تعديل: '.Str::limit($reason, 140),
                $this->url($content),
            );
        }
    }

    /** Give an approved content (with no design yet) to another Designer of its type. */
    public function assignDesigner(Content $content, User $by, int $designerId): Content
    {
        $this->authorize($by->isLead());

        return DB::transaction(function () use ($content, $by, $designerId) {
            $content = $this->fresh($content);
            $this->expect($content, S::Approved);
            if ($content->design()->exists()) {
                throw ValidationException::withMessages(['designer_id' => 'الديزاينر رفع الديزاين بالفعل، مينفعش يتغير دلوقتي.']);
            }
            $designer = $this->pickDesigner($content, $designerId, required: true);
            if ($designer->id === $content->designer_id) {
                return $content;
            }
            $old = $content->designer;
            $content->fill(['designer_id' => $designer->id, 'claimed_at' => now()])->save();
            $this->log($content, $by, 'assigned', ($old ? 'من '.$old->name.' ' : '').'إلى '.$designer->name);
            $this->notifyDesigner($content, $designer);
            if ($old && $old->id !== $designer->id) {
                $this->notifier->send($old, 'content_unassigned', '"'.$content->title.'" ('.$content->client->name.') اتنقل لديزاينر تاني', route('designs.index'));
            }

            return $content;
        });
    }

    /**
     * Move a content (and its creative) to another day of the same brand: a plan day ($slot)
     * or an extra day ($date). If that plan day has a content, the two swap days.
     */
    public function move(Content $content, User $by, ?Slot $slot = null, ?CarbonImmutable $date = null): Content
    {
        $this->authorize($by->isLead());

        return DB::transaction(function () use ($content, $by, $slot, $date) {
            $content = $this->fresh($content);
            if ($content->creative?->status === CreativeStatus::Published) {
                throw ValidationException::withMessages(['move' => 'الكرييتف ده اتنشر خلاص، مينفعش يتنقل.']);
            }
            if ($slot) {
                abort_unless($slot->client_id === $content->client_id, 404);
                if ($slot->id === $content->slot_id) {
                    return $content;
                }
                if (Creative::where('slot_id', $slot->id)->whereNull('content_id')->exists()) {
                    throw ValidationException::withMessages(['move' => 'اليوم ده عليه كرييتف قديم من غير كونتنت. افتحه من صفحة العميل.']);
                }
            } elseif (! $date) {
                throw ValidationException::withMessages(['move' => 'اختار اليوم.']);
            }

            $other = $slot ? Content::with('creative')->where('slot_id', $slot->id)->lockForUpdate()->first() : null;
            if ($other?->creative?->status === CreativeStatus::Published) {
                throw ValidationException::withMessages(['move' => 'اليوم ده عليه كرييتف اتنشر، مينفعش يتبدل.']);
            }

            $from = [$content->slot_id, $content->date];
            $to = [$slot?->id, $slot?->date ?? $date];

            // slot_id is unique: free both before placing them.
            $content->update(['slot_id' => null]);
            $content->creative?->update(['slot_id' => null]);
            if ($other) {
                $other->update(['slot_id' => null]);
                $other->creative?->update(['slot_id' => null]);
                $this->place($other, $from[0], $from[1]);
                $this->log($other, $by, 'moved', 'اتبدل مع "'.$content->title.'" → '.$this->dayLabel($other));
            }
            $this->place($content, $to[0], $to[1]);
            $this->log($content, $by, 'moved', ($other ? 'اتبدل مع "'.$other->title.'" → ' : '').$this->dayLabel($content));

            foreach (array_filter([$content, $other]) as $moved) {
                $this->notifyMoved($moved->fresh(['creative', 'client', 'writer', 'designer']), $by);
            }

            return $content->fresh();
        });
    }

    // ---- Helpers -------------------------------------------------------------

    public function log(Content $content, ?User $by, string $type, ?string $note = null): void
    {
        ContentEvent::create(['content_id' => $content->id, 'user_id' => $by?->id, 'type' => $type, 'note' => $note]);
    }

    public function url(Content $content): string
    {
        return route('contents.index', ['client' => $content->client_id, 'month' => $content->date->format('Y-m'), 'content' => $content->id]);
    }

    public function dayLabel(Content $content): string
    {
        return ($content->slot_id ? 'بوست الخطة' : 'يوم إضافي').' '.$content->date->translatedFormat('l j F');
    }

    /** @return array{0: ?int, 1: CarbonImmutable} */
    private function placeOn(Client $client, ?Slot $slot, ?CarbonImmutable $date): array
    {
        if ($slot) {
            abort_unless($slot->client_id === $client->id, 404);
            if (Content::where('slot_id', $slot->id)->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['date' => 'اليوم ده عليه كونتنت بالفعل.']);
            }
            if (Creative::where('slot_id', $slot->id)->exists()) {
                throw ValidationException::withMessages(['date' => 'اليوم ده عليه كرييتف بالفعل.']);
            }

            return [$slot->id, $slot->date];
        }
        if (! $date) {
            throw ValidationException::withMessages(['date' => 'اختار اليوم.']);
        }
        if ($date->lt(PlanScheduler::today())) {
            throw ValidationException::withMessages(['date' => 'اليوم ده فات. اختار النهارده أو بعده.']);
        }

        return [null, $date];
    }

    private function place(Content $content, ?int $slotId, CarbonImmutable $date): void
    {
        $content->update(['slot_id' => $slotId, 'date' => $date->toDateString()]);
        $content->creative?->update(['slot_id' => $slotId, 'date' => $date->toDateString()]);
    }

    private function pickDesigner(Content $content, ?int $designerId, bool $required): ?User
    {
        $designers = $this->designersFor($content->client, $content->type);
        $designer = $designerId ? $designers->firstWhere('id', $designerId) : null;
        if ($designer || ! $required) {
            return $designer;
        }
        if ($designers->isEmpty()) {
            throw ValidationException::withMessages(['designer_id' => 'مفيش ديزاينر '.$content->type->label().' على '.$content->client->name.'. ضيف واحد لفريق البراند الأول.']);
        }

        throw ValidationException::withMessages(['designer_id' => 'اختار الديزاينر اللي هيشتغل عليه.']);
    }

    private function notifyDesigner(Content $content, User $designer): void
    {
        $this->notifier->send(
            $designer,
            'content_ready',
            'كونتنت جديد عليك لـ '.$content->client->name.' يوم '.$content->date->translatedFormat('l j F').': "'.$content->title.'"',
            route('designs.index', ['month' => $content->date->format('Y-m'), 'content' => $content->id]),
        );
    }

    private function notifyMoved(Content $content, User $by): void
    {
        $text = '"'.$content->title.'" ('.$content->client->name.') اتنقل لـ '.$this->dayLabel($content);
        $people = collect([$content->writer, $content->designer])->filter()->unique('id')->reject(fn ($u) => $u->id === $by->id);
        $this->notifier->send($people, 'content_moved', $text, $this->url($content));
        if ($content->creative?->status === CreativeStatus::Approved) {
            $this->notifier->send($content->client->moderators()->get(), 'content_moved', $text, route('publishing.index', ['creative' => $content->creative->id]));
        }
    }

    private function notifyLeads(Content $content, User $by, bool $again): void
    {
        $this->notifier->send(
            $this->notifier->leads(),
            'content_submitted',
            $by->name.($again ? ' عدّل وبعت تاني ' : ' كتب كونتنت ').'"'.$content->title.'" ('.$content->client->name.'، '.$content->date->translatedFormat('j F').') للموافقة',
            $this->url($content),
        );
    }

    private function reason(string $reason): string
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'اكتب سبب طلب التعديل.']);
        }

        return $reason;
    }

    /** @param  array<string, mixed>  $data */
    private function only(array $data, bool $required): array
    {
        $out = [];
        foreach (self::FIELDS as $key) {
            if (array_key_exists($key, $data)) {
                $value = is_string($data[$key]) ? trim($data[$key]) : $data[$key];
                $out[$key] = $value === '' ? null : $value;
            }
        }
        if (isset($out['type'])) {
            $out['type'] = $out['type'] instanceof Specialty ? $out['type'] : Specialty::tryFrom((string) $out['type']);
        }

        $errors = [];
        if (array_key_exists('references', $out)) {
            $refs = [];
            foreach (array_values((array) ($out['references'] ?? [])) as $i => $ref) {
                $ref = trim((string) $ref);
                if ($ref === '') {
                    continue;
                }
                if (! filter_var($ref, FILTER_VALIDATE_URL) || ! preg_match('#^https?://#i', $ref) || mb_strlen($ref) > 500) {
                    $errors['references.'.$i] = 'لينك الريفرنس لازم يبدأ بـ https://';
                }
                $refs[] = $ref;
            }
            if (count($refs) > self::MAX_REFERENCES) {
                $errors['references'] = 'أقصى عدد '.self::MAX_REFERENCES.' ريفرنسات.';
            }
            $out['references'] = $refs ?: null;
        }

        foreach (['title' => 'اكتب عنوان للكونتنت.', 'body' => 'اكتب الكونتنت نفسه.', 'type' => 'اختار محتاج جرافيك ولا فيديو.'] as $key => $message) {
            if (($required && ! isset($out[$key])) || (array_key_exists($key, $out) && $out[$key] === null)) {
                $errors[$key] = $message;
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $out;
    }

    private function fresh(Content $content): Content
    {
        return Content::with(['client', 'writer', 'designer', 'design', 'creative'])->lockForUpdate()->findOrFail($content->id);
    }

    private function expect(Content $content, S ...$allowed): void
    {
        if (! $content->hasStatus(...$allowed)) {
            throw ValidationException::withMessages(['status' => 'الكونتنت حالته اتغيرت ('.$content->status->label().'). حدّث الصفحة.']);
        }
    }

    private function expectVersion(Content $content, ?int $seenVersion): void
    {
        if ($seenVersion !== null && $this->version($content) !== $seenVersion) {
            throw ValidationException::withMessages(['status' => 'الكونتنت اتعدّل وانت بتراجعه. راجع النسخة الجديدة الأول.']);
        }
    }

    private function authorize(bool $allowed): void
    {
        abort_unless($allowed, 403);
    }
}
