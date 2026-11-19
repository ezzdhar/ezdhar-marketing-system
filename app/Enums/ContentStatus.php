<?php

namespace App\Enums;

/**
 * A Content Creator's text goes straight to the Lead:
 *   awaiting_approval → approved (ready for a Designer of its type)
 *   awaiting_approval → needs_edits (reason required) → awaiting_approval
 * After approval its design is tracked on the design (designs.content_id).
 */
enum ContentStatus: string
{
    case AwaitingApproval = 'awaiting_approval';
    case NeedsEdits = 'needs_edits';
    case Approved = 'approved';

    public function label(): string
    {
        return match ($this) {
            self::AwaitingApproval => 'مستني الموافقة',
            self::NeedsEdits => 'محتاج تعديل',
            self::Approved => 'اتوافق عليه',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::AwaitingApproval => 'warning',
            self::NeedsEdits => 'danger',
            self::Approved => 'info',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::AwaitingApproval => 'hourglass',
            self::NeedsEdits => 'message-square-warning',
            self::Approved => 'badge-check',
        };
    }

    /** @return list<string> */
    public static function openValues(): array
    {
        return [self::AwaitingApproval->value, self::NeedsEdits->value];
    }
}
