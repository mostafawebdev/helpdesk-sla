<?php

namespace App\Enums;

enum SlaState: string
{
    case OnTrack = 'on_track';
    case AtRisk = 'at_risk';
    case Paused = 'paused';
    case Breached = 'breached';
    case Met = 'met';
    case Missed = 'missed';

    public function label(): string
    {
        return match ($this) {
            self::OnTrack => 'On track',
            self::AtRisk => 'At risk',
            self::Paused => 'Paused',
            self::Breached => 'Breached',
            self::Met => 'Met',
            self::Missed => 'Missed',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::OnTrack => 'ok',
            self::AtRisk => 'warn',
            self::Paused => 'idle',
            self::Breached, self::Missed => 'bad',
            self::Met => 'done',
        };
    }
}
