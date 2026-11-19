<?php

namespace App\Enums;

/**
 * A Designer's upload goes straight to the Lead:
 *   awaiting_approval → approved   (then an Admin can use it in a creative)
 *   awaiting_approval → needs_edits (reason required) → awaiting_approval
 */
enum DesignStatus: string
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

    /** Still the Designer's: blocks deactivating them until reassigned. */
    public static function openValues(): array
    {
        return [self::AwaitingApproval->value, self::NeedsEdits->value];
    }
}
