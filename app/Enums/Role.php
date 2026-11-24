<?php

namespace App\Enums;

enum Role: string
{
    case Lead = 'lead';
    case Moderator = 'moderator';
    case ContentCreator = 'content_creator';
    case Designer = 'designer';
    case Developer = 'developer';

    public function label(): string
    {
        return match ($this) {
            self::Lead => 'Team Leader',
            self::Moderator => 'Moderator',
            self::ContentCreator => 'Content Creator',
            self::Designer => 'Designer',
            self::Developer => 'Developer',
        };
    }

    public function arabicLabel(): string
    {
        return match ($this) {
            self::Lead => 'تيم ليدر',
            self::Moderator => 'مودريتور',
            self::ContentCreator => 'كونتنت كرييتور',
            self::Designer => 'ديزاينر',
            self::Developer => 'ديفلوبر',
        };
    }

    /**
     * Roles the Lead can give, in display order. An employee may hold several of them;
     * Team Leader is a role of its own and is not combined with the others.
     *
     * @return list<self>
     */
    public static function assignable(): array
    {
        return [self::Lead, self::Moderator, self::ContentCreator, self::Designer, self::Developer];
    }

    /** Roles that can't be combined with others: Team Leader (full access) and Developer (suggestions only). */
    public function standsAlone(): bool
    {
        return in_array($this, [self::Lead, self::Developer], true);
    }

    /** Roles that are assigned per client (everything but the Team Leader, who sees all). */
    public static function clientRoles(): array
    {
        return [self::ContentCreator, self::Designer, self::Moderator];
    }

    /** Lower comes first: decides a multi-role user's home page and their "main" role. */
    public function priority(): int
    {
        return array_search($this, self::assignable(), true);
    }

    /** Plural Arabic label, for lists of people. */
    public function pluralLabel(): string
    {
        return match ($this) {
            self::Lead => 'التيم ليدرز',
            self::Moderator => 'المودريتورز',
            self::ContentCreator => 'الكونتنت كرييتورز',
            self::Designer => 'الديزاينرز',
            self::Developer => 'الديفلوبرز',
        };
    }
}
