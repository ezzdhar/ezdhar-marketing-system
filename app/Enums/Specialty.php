<?php

namespace App\Enums;

/** A Designer's specialty: only a title (and the type of their designs), same permissions. */
enum Specialty: string
{
    case Graphic = 'graphic';
    case Video = 'video';

    public function label(): string
    {
        return match ($this) {
            self::Graphic => 'جرافيك',
            self::Video => 'فيديو',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Graphic => 'image',
            self::Video => 'clapperboard',
        };
    }
}
