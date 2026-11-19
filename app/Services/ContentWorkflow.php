<?php

namespace App\Services;

use App\Enums\ContentStatus as S;
use App\Enums\Role;
use App\Enums\Specialty;
use App\Models\Client;
use App\Models\Content;
use App\Models\ContentEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Content Creators' texts:
 *
 *   writer submits → awaiting_approval → (Lead) approved → a Designer of its type takes it
 *                                      → (Lead) needs_edits, reason required → writer fixes → awaiting_approval
 *
 * Once taken, the Designer uploads the design for it (DesignWorkflow::create with the content),
 * and the Lead reviews design and text together; edits asked at that stage go to the Designer.
 * The writer can edit or delete the text until it is approved. Every change writes a
 * content_events row.
 */
class ContentWorkflow
{
    public const FIELDS = ['title', 'body', 'notes', 'type'];

    public function __construct(private Notifier $notifier) {}

    // ---- Permissions -------------------------------------------------------

    public function canCreate(User $user, Client $client): bool
    {
        return ! $client->isArchived() && $client->hasMember($user, Role::ContentCreator);
    }

    public function canEdit(User $user, Content $content): bool
    {
        return $content->writer_id === $user->id
            && $content->hasStatus(S::AwaitingApproval, S::NeedsEdits)
            && $this->canCreate($user, $content->client);
    }

    /** A Designer of the brand whose specialty matches the content's type. */
    public function canDesign(User $user, Content $content): bool
    {
        return $content->status === S::Approved
            && ! $content->client->isArchived()
            && $content->client->hasMember($user, Role::Designer)
            && ($user->specialty ?? Specialty::Graphic) === $content->type;
    }

    // ---- Writer --------------------------------------------------------------

    /** @param  array<string, mixed>  $data  title, body, type (graphic|video), notes */
    public function create(Client $client, User $by, array $data): Content
    {
        $this->authorize($this->canCreate($by, $client));
        $data = $this->only($data, required: true);

        return DB::transaction(function () use ($client, $by, $data) {
            $content = Content::create($data + [
                'client_id' => $client->id,
                'writer_id' => $by->id,
                'status' => S::AwaitingApproval,
                'submitted_at' => now(),
            ]);
            $this->log($content, $by, 'submitted');
            $this->notifyLeads($content, $by, again: false);

            return $content;
        });
    }

    /** @param  array<string, mixed>  $data */
    public function update(Content $content, User $by, array $data): Content
    {
        return DB::transaction(function () use ($content, $by, $data) {
            $content = $this->fresh($content);
            $this->authorize($this->canEdit($by, $content));

            $content->fill($this->only($data, required: false));
            $resubmit = $content->status === S::NeedsEdits;
            if (! $content->isDirty() && ! $resubmit) {
                return $content;
            }

            if ($resubmit) {
                $content->fill(['status' => S::AwaitingApproval, 'submitted_at' => now()])->save();
                $this->log($content, $by, 'resubmitted');
                $this->notifyLeads($content, $by, again: true);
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
            $this->authorize($this->canEdit($by, $content));
            $content->delete();
        });
    }

    // ---- Lead ----------------------------------------------------------------

    public function version(Content $content): int
    {
        return (int) ContentEvent::where('content_id', $content->id)->max('id');
    }

    public function approve(Content $content, User $by, ?int $seenVersion = null): Content
    {
        $this->authorize($by->isLead());

        return DB::transaction(function () use ($content, $by, $seenVersion) {
            $content = $this->fresh($content);
            $this->expect($content, S::AwaitingApproval);
            $this->expectVersion($content, $seenVersion);

            $content->fill(['status' => S::Approved, 'approved_at' => now(), 'approved_by' => $by->id, 'rejection_reason' => null])->save();
            $this->log($content, $by, 'approved');

            if ($content->writer) {
                $this->notifier->send($content->writer, 'content_approved', 'اتوافق على "'.$content->title.'" ('.$content->client->name.') وراح للديزاينرز', route('contents.index', ['content' => $content->id]));
            }
            $designers = $content->client->designers()->get()->filter(fn (User $u) => ($u->specialty ?? Specialty::Graphic) === $content->type);
            $this->notifier->send(
                $designers,
                'content_ready',
                'كونتنت جديد محتاج '.$content->type->label().' لـ '.$content->client->name.': "'.$content->title.'"',
                route('designs.index', ['tab' => 'contents']),
            );

            return $content;
        });
    }

    public function reject(Content $content, User $by, string $reason, ?int $seenVersion = null): Content
    {
        $this->authorize($by->isLead());
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'اكتب سبب طلب التعديل.']);
        }

        return DB::transaction(function () use ($content, $by, $reason, $seenVersion) {
            $content = $this->fresh($content);
            $this->expect($content, S::AwaitingApproval);
            $this->expectVersion($content, $seenVersion);

            $content->fill(['status' => S::NeedsEdits, 'rejection_reason' => $reason])->save();
            $this->log($content, $by, 'rejected', $reason);

            if ($content->writer) {
                $this->notifier->send($content->writer, 'content_rejected', '"'.$content->title.'" ('.$content->client->name.') محتاج تعديل: '.Str::limit($reason, 140), route('contents.index', ['content' => $content->id]));
            }

            return $content;
        });
    }

    // ---- Designer --------------------------------------------------------------

    /** Take an approved content to design it, so no other Designer starts on it too. */
    public function claim(Content $content, User $by): Content
    {
        return DB::transaction(function () use ($content, $by) {
            $content = $this->fresh($content);
            $this->authorize($this->canDesign($by, $content));
            if ($content->designer_id && $content->designer_id !== $by->id) {
                throw ValidationException::withMessages(['content' => 'ديزاينر تاني بدأ يشتغل على الكونتنت ده.']);
            }
            if ($content->design()->exists()) {
                throw ValidationException::withMessages(['content' => 'الكونتنت ده اترفعله ديزاين بالفعل.']);
            }
            if (! $content->designer_id) {
                $content->fill(['designer_id' => $by->id, 'claimed_at' => now()])->save();
                $this->log($content, $by, 'claimed');
            }

            return $content;
        });
    }

    /** Give it back before uploading a design, so another Designer can take it. */
    public function unclaim(Content $content, User $by): Content
    {
        return DB::transaction(function () use ($content, $by) {
            $content = $this->fresh($content);
            $this->authorize($content->designer_id === $by->id || $by->isLead());
            if ($content->design()->exists()) {
                throw ValidationException::withMessages(['content' => 'اترفع ديزاين للكونتنت ده. امسح الديزاين الأول لو عايز تسيبه.']);
            }
            $content->fill(['designer_id' => null, 'claimed_at' => null])->save();
            $this->log($content, $by, 'unclaimed');

            return $content;
        });
    }

    // ---- Helpers -------------------------------------------------------------

    public function log(Content $content, ?User $by, string $type, ?string $note = null): void
    {
        ContentEvent::create(['content_id' => $content->id, 'user_id' => $by?->id, 'type' => $type, 'note' => $note]);
    }

    private function notifyLeads(Content $content, User $by, bool $again): void
    {
        $this->notifier->send(
            $this->notifier->leads(),
            'content_submitted',
            $by->name.($again ? ' عدّل وبعت تاني ' : ' كتب كونتنت ').'"'.$content->title.'" ('.$content->client->name.') للموافقة',
            route('contents.index', ['content' => $content->id]),
        );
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
        return Content::with(['client', 'writer'])->lockForUpdate()->findOrFail($content->id);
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
