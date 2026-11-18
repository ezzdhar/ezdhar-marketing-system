<?php

namespace App\Enums;

enum Role: string
{
    case Lead = 'lead';
    case Admin = 'admin';
    case Moderator = 'moderator';

    public function label(): string
    {
        return match ($this) {
            self::Lead => 'Team Leader',
            self::Admin => 'Administrator',
            self::Moderator => 'Moderator',
        };
    }

    public function arabicLabel(): string
    {
        return match ($this) {
            self::Lead => 'تيم ليدر',
            self::Admin => 'أدمن',
            self::Moderator => 'مودريتور',
        };
    }

    /** Roles the Lead can assign when creating employees (there is only one Lead). */
    public static function assignable(): array
    {
        return [self::Admin, self::Moderator];
    }
}
