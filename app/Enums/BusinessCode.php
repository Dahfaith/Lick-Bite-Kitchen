<?php

namespace App\Enums;

enum BusinessCode: string
{
    case LickAndBite = 'lick_and_bite';
    case PitchAndThread = 'pitch_and_thread';

    public function displayName(): string
    {
        return match ($this) {
            self::LickAndBite => 'Lick & Bite Kitchen',
            self::PitchAndThread => 'PITCH & THREAD',
        };
    }

    public function tagline(): string
    {
        return match ($this) {
            self::LickAndBite => 'Fresh meals, dine-in reservations & fast delivery in Osogbo and Ilesha.',
            self::PitchAndThread => 'Authentic football jerseys with branch-verified stock in Osogbo and Ilesha.',
        };
    }

    public function themeAttribute(): string
    {
        return match ($this) {
            self::LickAndBite => 'kitchen',
            self::PitchAndThread => 'jersey',
        };
    }
}
