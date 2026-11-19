<?php

namespace App\Enums;

enum Role: string
{
    case Lead = 'lead';
    case Admin = 'admin';
    case Moderator = 'moderator';
    case Designer = 'designer';

    public function label(): string
    {
        return match ($this) {
            self::Lead => 'Team Leader',
            self::Admin => 'Administrator',
            self::Moderator => 'Moderator',
            self::Designer => 'Designer',
        };
    }

    public function arabicLabel(): string
    {
        return match ($this) {
            self::Lead => 'تيم ليدر',
            self::Admin => 'أدمن',
            self::Moderator => 'مودريتور',
            self::Designer => 'ديزاينر',
        };
    }

    /** Roles the Lead can assign when creating employees (there is only one Lead). */
    public static function assignable(): array
    {
        return [self::Admin, self::Moderator, self::Designer];
    }
}
