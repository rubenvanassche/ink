<?php

namespace App\Frame\DateCards;

/*
 * The groups of section 11 of docs/ARCHITECTURE.md. The default priorities follow them: a
 * family day wins, then one day cards, then periods, then weather, then the plain card.
 */
enum DateCardRuleKind: string
{
    case Forced = 'forced';
    case Personal = 'personal';
    case Day = 'day';
    case Period = 'period';
    case Weather = 'weather';
}
