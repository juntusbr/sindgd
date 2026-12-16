<?php

declare(strict_types=1);

namespace App\Support;

/**
 * contribution_rates.aliquot is stored as a decimal fraction (0.002 = 0,20%).
 * Forms, CSV and labels use percent points (0.20 = 0,20%).
 */
final class ContributionAliquot
{
    public static function percentPointsToFraction(float $percentPoints): float
    {
        return round($percentPoints / 100, 6);
    }

    public static function fractionToPercentPoints(float $fraction): float
    {
        return round($fraction * 100, 6);
    }
}