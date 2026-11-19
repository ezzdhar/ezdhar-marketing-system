<?php

namespace App\Enums;

/**
 * A Content Creator's text for a day goes straight to the Lead:
 *   (requested: the Lead asked for it, the writer hasn't written it yet) → awaiting_approval
 *   awaiting_approval → approved (the Lead assigns it to a Designer of its type)
 *   awaiting_approval → needs_edits (reason required) → awaiting_approval
 * After approval its design is tracked on the design (designs.content_id).
 */
enum ContentStatus: string
{
    case Requested = 'requested';
    case AwaitingApproval = 'awaiting_approval';
    case NeedsEdits = 'needs_edits';
    case Approved = 'approved';

    public function label(): string
    {
        return match ($this) {
            self::Requested => 'مطلوب كتابته',
            self::AwaitingApproval => 'مستني الموافقة',
            self::NeedsEdits => 'محتاج تعديل',
            self::Approved => 'اتوافق عليه',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Requested => 'neutral',
            self::AwaitingApproval => 'warning',
            self::NeedsEdits => 'danger',
            self::Approved => 'info',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Requested => 'notebook-pen',
            self::AwaitingApproval => 'hourglass',
            self::NeedsEdits => 'message-square-warning',
            self::Approved => 'badge-check',
        };
    }

    /** @return list<string> */
    public static function openValues(): array
    {
        return [self::Requested->value, self::AwaitingApproval->value, self::NeedsEdits->value];
    }
}
