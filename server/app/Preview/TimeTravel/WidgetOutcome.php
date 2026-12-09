<?php

namespace App\Preview\TimeTravel;

/*
 * Why a widget is or is not in the band of a frame. The order of the cases is the order of the
 * time travel page: the shown ones, then the near misses, then the widgets that had nothing.
 */
enum WidgetOutcome: string
{
    case Pinned = 'pinned';
    case Won = 'won';
    case ScoreTooLow = 'score-too-low';
    case BelowThreshold = 'below-threshold';
    case OutsideItsTime = 'outside-its-time';
    case NothingToReport = 'nothing-to-report';
    case NoData = 'no-data';
    case SourceMissing = 'source-missing';
    case NotConnected = 'not-connected';

    public function label(): string
    {
        return match ($this) {
            self::Pinned => 'Pinned',
            self::Won => 'Won its place',
            self::ScoreTooLow => 'Score too low',
            self::BelowThreshold => 'Below its threshold',
            self::OutsideItsTime => 'Outside its hours',
            self::NothingToReport => 'Nothing to report',
            self::NoData => 'No data',
            self::SourceMissing => 'Source missing',
            self::NotConnected => 'Not connected',
        };
    }

    public function isShown(): bool
    {
        return in_array($this, [self::Pinned, self::Won], true);
    }

    public function isCandidate(): bool
    {
        return $this->isShown() || $this === self::ScoreTooLow;
    }

    public function order(): int
    {
        return array_search($this, self::cases(), true);
    }
}
