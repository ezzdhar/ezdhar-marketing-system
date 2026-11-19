<?php

namespace App\Services;

use App\Enums\DesignStatus as S;
use App\Enums\Specialty;
use App\Models\Client;
use App\Models\Content;
use App\Models\Design;
use App\Models\DesignEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Designers' uploads. A design is for a brand, not a day:
 *
 *   Designer uploads → awaiting_approval → (Lead) approved → an Admin uses it in one creative
 *                                        → (Lead) needs_edits, reason required → Designer fixes → awaiting_approval
 *
 * The Designer can edit or delete it until it is approved; then it is read-only.
 * Every change writes a design_events row.
 */
class DesignWorkflow
{
    public const FIELDS = ['title', 'link', 'notes'];

    public function __construct(private Notifier $notifier) {}

    // ---- Permissions -------------------------------------------------------

    public function canCreate(User $user, Client $client): bool
    {
        return ! $client->isArchived() && $client->hasDesigner($user);
    }

    /** The Designer who uploaded it, while it is not approved yet. */
    public function canEdit(User $user, Design $design): bool
    {
        return $design->designer_id === $user->id
            && $design->hasStatus(S::AwaitingApproval, S::NeedsEdits)
            && $this->canCreate($user, $design->client);
    }

    // ---- Designer actions ----------------------------------------------------

    /**
     * @param  array<string, mixed>  $data  title, link, notes
     * @param  Content|null  $content  a Content Creator's approved text this design is made for;
     *                                 then the Lead reviews both together
     */
    public function create(Client $client, User $by, array $data, ?Content $content = null): Design
    {
        $this->authorize($this->canCreate($by, $client));
        if ($content && ! isset($data['title'])) {
            $data['title'] = $content->title;
        }
        $data = $this->only($data, required: true);

        return DB::transaction(function () use ($client, $by, $data, $content) {
            if ($content) {
                abort_unless($content->client_id === $client->id, 404);
                $content = app(ContentWorkflow::class)->claim($content, $by); // locks it; refuses if someone else took it
                if (Design::where('content_id', $content->id)->exists()) {
                    throw ValidationException::withMessages(['link' => 'الكونتنت ده اترفعله ديزاين بالفعل.']);
                }
            }

            $design = Design::create($data + [
                'client_id' => $client->id,
                'designer_id' => $by->id,
                'content_id' => $content?->id,
                'type' => $content?->type ?? $by->specialty ?? Specialty::Graphic,
                'status' => S::AwaitingApproval,
                'submitted_at' => now(),
            ]);
            $this->log($design, $by, 'submitted', $content ? 'على كونتنت "'.$content->title.'"' : null);
            if ($content) {
                app(ContentWorkflow::class)->log($content, $by, 'designed');
            }
            $this->notifyLead($design, $by, again: false);

            return $design;
        });
    }

    /**
     * Save the Designer's edits. A design sent back for edits goes to the Lead again.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Design $design, User $by, array $data): Design
    {
        return DB::transaction(function () use ($design, $by, $data) {
            $design = $this->fresh($design);
            $this->authorize($this->canEdit($by, $design));

            $design->fill($this->only($data, required: false));
            $resubmit = $design->status === S::NeedsEdits;

            if (! $design->isDirty() && ! $resubmit) {
                return $design;
            }

            if ($resubmit) {
                $design->fill(['status' => S::AwaitingApproval, 'submitted_at' => now()])->save();
                $this->log($design, $by, 'resubmitted');
                $this->notifyLead($design, $by, again: true);
            } else {
                $design->save();
                $this->log($design, $by, 'updated');
            }

            return $design;
        });
    }

    public function delete(Design $design, User $by): void
    {
        DB::transaction(function () use ($design, $by) {
            $design = $this->fresh($design);
            $this->authorize($this->canEdit($by, $design));
            $design->delete();
        });
    }

    // ---- Lead actions --------------------------------------------------------

    /** Latest history row id, so a decision on content that changed meanwhile is refused. */
    public function version(Design $design): int
    {
        return (int) DesignEvent::where('design_id', $design->id)->max('id');
    }

    public function approve(Design $design, User $by, ?int $seenVersion = null): Design
    {
        $this->authorize($by->isLead());

        return DB::transaction(function () use ($design, $by, $seenVersion) {
            $design = $this->fresh($design);
            $this->expect($design, S::AwaitingApproval);
            $this->expectVersion($design, $seenVersion);

            $design->fill(['status' => S::Approved, 'approved_at' => now(), 'approved_by' => $by->id, 'rejection_reason' => null])->save();
            $this->log($design, $by, 'approved');

            if ($design->content?->writer) {
                $this->notifier->send($design->content->writer, 'design_approved', 'اتوافق على الكونتنت "'.$design->content->title.'" مع الديزاين بتاعه ('.$design->client->name.')، وراحوا للأدمن', route('contents.index', ['content' => $design->content_id]));
            }
            if ($design->designer) {
                $this->notifier->send($design->designer, 'design_approved', 'اتوافق على "'.$design->title.'" ('.$design->client->name.')', route('designs.index', ['tab' => 'approved']));
            }
            $this->notifier->send(
                $design->client->admins()->get(),
                'design_approved',
                'ديزاين جديد جاهز لـ '.$design->client->name.': "'.$design->title.'". اختاره من فورم الكرييتف وحدد يومه.',
                route('designs.index', ['tab' => 'available', 'client' => $design->client_id]),
            );

            return $design;
        });
    }

    public function reject(Design $design, User $by, string $reason, ?int $seenVersion = null): Design
    {
        $this->authorize($by->isLead());
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'اكتب سبب طلب التعديل.']);
        }

        return DB::transaction(function () use ($design, $by, $reason, $seenVersion) {
            $design = $this->fresh($design);
            $this->expect($design, S::AwaitingApproval);
            $this->expectVersion($design, $seenVersion);

            $design->fill(['status' => S::NeedsEdits, 'rejection_reason' => $reason])->save();
            $this->log($design, $by, 'rejected', $reason);

            if ($design->designer) {
                $this->notifier->send($design->designer, 'design_rejected', '"'.$design->title.'" ('.$design->client->name.') محتاج تعديل: '.Str::limit($reason, 140), route('designs.index', ['design' => $design->id]));
            }

            return $design;
        });
    }

    // ---- Helpers -----------------------------------------------------------

    public function log(Design $design, ?User $by, string $type, ?string $note = null): void
    {
        DesignEvent::create(['design_id' => $design->id, 'user_id' => $by?->id, 'type' => $type, 'note' => $note]);
    }

    private function notifyLead(Design $design, User $by, bool $again): void
    {
        if (($leads = $this->notifier->leads())->isNotEmpty()) {
            $this->notifier->send(
                $leads,
                'design_submitted',
                $by->name.($again ? ' عدّل وبعت تاني ' : ' رفع ديزاين ').'"'.$design->title.'" ('.$design->client->name.')'.($design->content_id ? ' مع الكونتنت بتاعه' : '').' للموافقة',
                route('designs.index', ['design' => $design->id]),
            );
        }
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

        $errors = [];
        foreach (['title' => 'اكتب عنوان للديزاين.', 'link' => 'حط لينك الديزاين.'] as $key => $message) {
            if (($required && ! isset($out[$key])) || (array_key_exists($key, $out) && $out[$key] === null)) {
                $errors[$key] = $message;
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $out;
    }

    private function fresh(Design $design): Design
    {
        return Design::with(['client', 'designer', 'content.writer'])->lockForUpdate()->findOrFail($design->id);
    }

    private function expect(Design $design, S ...$allowed): void
    {
        if (! $design->hasStatus(...$allowed)) {
            throw ValidationException::withMessages(['status' => 'الديزاين حالته اتغيرت ('.$design->status->label().'). حدّث الصفحة.']);
        }
    }

    private function expectVersion(Design $design, ?int $seenVersion): void
    {
        if ($seenVersion !== null && $this->version($design) !== $seenVersion) {
            throw ValidationException::withMessages(['status' => 'الديزاينر عدّل الديزاين وانت بتراجعه. راجع النسخة الجديدة الأول.']);
        }
    }

    private function authorize(bool $allowed): void
    {
        abort_unless($allowed, 403);
    }
}
