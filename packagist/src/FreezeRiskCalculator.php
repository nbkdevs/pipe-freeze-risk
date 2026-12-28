<?php
declare(strict_types=1);

namespace LakeStevensWater\PipeFreeze;

use InvalidArgumentException;

final class FreezeRiskCalculator
{
    public const LOCATION_WEIGHT = [
        'unheated_crawlspace' => 28,
        'exterior_wall' => 25,
        'attic' => 26,
        'unheated_garage' => 20,
        'interior_heated' => 4,
    ];

    public const MATERIAL_WEIGHT = [
        'copper' => 14,
        'galvanized' => 14,
        'pvc' => 11,
        'pex' => 6,
    ];

    public static function assess(
        float $tempF,
        float $durationHours = 12.0,
        string $location = 'unheated_crawlspace',
        string $material = 'copper',
        bool $insulated = false,
        bool $dripping = false
    ): array {
        if (!isset(self::LOCATION_WEIGHT[$location])) {
            throw new InvalidArgumentException("Unsupported location: $location");
        }
        if (!isset(self::MATERIAL_WEIGHT[$material])) {
            throw new InvalidArgumentException("Unsupported material: $material");
        }

        $tempScore = $tempF <= 10 ? 48 : ($tempF <= 20 ? 38 : ($tempF <= 28 ? 24 : ($tempF <= 32 ? 12 : 0)));
        $durScore = $durationHours >= 24 ? 18 : ($durationHours >= 8 ? 10 : 4);
        $score = $tempScore + $durScore + self::LOCATION_WEIGHT[$location] + self::MATERIAL_WEIGHT[$material];
        if ($insulated) { $score -= 14; }
        if ($dripping) { $score -= 12; }
        $score = max(0, min(100, $score));

        $band = $score >= 75 ? 'Critical' : ($score >= 50 ? 'High' : ($score >= 25 ? 'Moderate' : 'Low'));

        $steps = [];
        if ($tempF <= 32) { $steps[] = 'Disconnect outdoor hoses and insulate exterior spigots.'; }
        if (!$insulated) { $steps[] = 'Install foam pipe sleeves on exposed crawl space or exterior wall lines.'; }
        if ($score >= 50 && !$dripping) { $steps[] = 'Leave a slow drip on the farthest faucet supplied by exposed lines.'; }
        if ($score >= 40) { $steps[] = 'Open vanity/sink cabinet doors and keep indoor heat at 55°F+.'; }

        return [
            'risk_score' => $score,
            'risk_band' => $band,
            'prevention_steps' => $steps,
            'disclaimer' => 'General winter preparedness estimate only. Not a substitute for a licensed plumber.',
        ];
    }
}
