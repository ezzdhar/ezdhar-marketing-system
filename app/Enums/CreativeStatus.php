<?php

namespace App\Enums;

/**
 * draft → awaiting_approval → approved → published
 * awaiting_approval → needs_edits (reason required) → awaiting_approval
 */
enum CreativeStatus: string
{
    case Draft = 'draft';
    case AwaitingApproval = 'awaiting_approval';
    case NeedsEdits = 'needs_edits';
    case Approved = 'approved';
    case Published = 'published';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'مسودة',
            self::AwaitingApproval => 'مستني الموافقة',
            self::NeedsEdits => 'محتاج تعديل',
            self::Approved => 'اتوافق عليه',
            self::Published => 'اتنشر',
        };
    }

    /** Badge tone; matches the progress bar colours (published green, approved blue, awaiting amber). */
    public function tone(): string
    {
        return match ($this) {
            self::Draft => 'neutral',
            self::AwaitingApproval => 'warning',
            self::NeedsEdits => 'danger',
            self::Approved => 'info',
            self::Published => 'success',
        };
    }

    /** Background/text of the creative's card in the calendar. */
    public function cardClasses(): string
    {
        return match ($this) {
            self::Draft => 'bg-ink-light text-ink-dark-active hover:bg-ink-light-active',
            self::AwaitingApproval => 'bg-amber-50 text-amber-900 hover:bg-amber-100',
            self::NeedsEdits => 'bg-danger-light text-danger-darker hover:bg-danger-light-active',
            self::Approved => 'bg-blue-50 text-blue-900 hover:bg-blue-100',
            self::Published => 'bg-brand-light text-brand-darker hover:bg-brand-light-active',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Draft => 'pencil-line',
            self::AwaitingApproval => 'hourglass',
            self::NeedsEdits => 'message-square-warning',
            self::Approved => 'badge-check',
            self::Published => 'circle-check-big',
        };
    }

    /** Still the Admin's work: counts as open work when deactivating an employee. */
    public function isUnfinished(): bool
    {
        return in_array($this, [self::Draft, self::AwaitingApproval, self::NeedsEdits], true);
    }

    /** @return list<string> */
    public static function unfinishedValues(): array
    {
        return [self::Draft->value, self::AwaitingApproval->value, self::NeedsEdits->value];
    }
}
