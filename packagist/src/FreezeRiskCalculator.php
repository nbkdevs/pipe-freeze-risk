<?php
declare(strict_types=1);

namespace LakeStevensWater\PipeFreeze;

use InvalidArgumentException;

/**
 * Pipe Freeze Risk Calculator (PHP).
 *
 * Scores residential pipe freeze risk (0-100) from outdoor temperature, cold-snap
 * duration, pipe location, material, diameter, insulation and mitigation, and
 * estimates a time-to-freeze window with prevention steps.
 *
 * Basis: pipes in unheated spaces commonly freeze when outdoor temperatures stay
 * at or below about 20°F for several hours (guidance cited by the Insurance
 * Institute for Business & Home Safety and university extension services).
 * Time-to-freeze uses a lumped cooling model and is a planning estimate.
 */
final class FreezeRiskCalculator
{
    public const VERSION = '1.0.0';

    /** location => [risk weight, exposure factor, label] */
    public const LOCATIONS = [
        'unheated_crawlspace' => [28, 0.85, 'Unheated crawl space'],
        'exterior_wall' => [25, 0.80, 'Exterior wall cavity'],
        'attic' => [26, 0.90, 'Unheated attic'],
        'unheated_garage' => [20, 0.90, 'Unheated garage'],
        'mobile_home_belly' => [30, 0.95, 'Mobile home belly / underbelly'],
        'interior_heated' => [4, 0.25, 'Interior heated space'],
    ];

    /** Kept for backwards compatibility with 1.0.0. */
    public const LOCATION_WEIGHT = [
        'unheated_crawlspace' => 28,
        'exterior_wall' => 25,
        'attic' => 26,
        'unheated_garage' => 20,
        'interior_heated' => 4,
    ];

    /** material => [risk weight, thermal factor, label] */
    public const MATERIALS = [
        'copper' => [14, 1.00, 'Copper'],
        'galvanized' => [14, 1.05, 'Galvanized steel'],
        'pvc' => [11, 1.20, 'PVC / CPVC'],
        'pex' => [6, 1.25, 'PEX'],
    ];

    public const MATERIAL_WEIGHT = [
        'copper' => 14,
        'galvanized' => 14,
        'pvc' => 11,
        'pex' => 6,
    ];

    /** insulation => [risk reduction, time factor, label] */
    public const INSULATION_LEVELS = [
        'none' => [0, 1.0, 'No insulation'],
        'foam_half_inch' => [10, 2.2, '1/2 in foam sleeve'],
        'foam_one_inch' => [16, 3.2, '1 in foam sleeve'],
        'heat_cable' => [20, 4.0, 'UL-listed heat cable + insulation'],
    ];

    public const DISCLAIMER = 'General winter preparedness estimate only. Not a substitute for a licensed plumber.';

    /**
     * Assess freeze risk.
     *
     * Options: insulation (none|foam_half_inch|foam_one_inch|heat_cable), diameter_in (0.5|0.75|1), wind_mph.
     * The legacy positional signature assess($tempF, $hours, $location, $material, $insulated, $dripping) still works.
     */
    public static function assess(
        float|int|string $tempF,
        float|int|string $durationHours = 12.0,
        string $location = 'unheated_crawlspace',
        string $material = 'copper',
        bool $insulated = false,
        bool $dripping = false,
        array $options = []
    ): array {
        $temp = self::number($tempF, 'tempF');
        if ($temp < -60 || $temp > 120) {
            throw new InvalidArgumentException('tempF must be between -60 and 120');
        }
        $hours = self::number($durationHours, 'durationHours');
        if ($hours <= 0 || $hours > 720) {
            throw new InvalidArgumentException('durationHours must be greater than 0 and at most 720');
        }
        $loc = self::key($location);
        $mat = self::key($material);
        if (!isset(self::LOCATIONS[$loc])) {
            throw new InvalidArgumentException("Unsupported location: $location. Use one of: " . implode(', ', array_keys(self::LOCATIONS)));
        }
        if (!isset(self::MATERIALS[$mat])) {
            throw new InvalidArgumentException("Unsupported material: $material. Use one of: " . implode(', ', array_keys(self::MATERIALS)));
        }
        $ins = isset($options['insulation']) && $options['insulation'] !== null && $options['insulation'] !== ''
            ? self::key((string) $options['insulation'])
            : ($insulated ? 'foam_half_inch' : 'none');
        if (!isset(self::INSULATION_LEVELS[$ins])) {
            throw new InvalidArgumentException("Unsupported insulation: $ins. Use one of: " . implode(', ', array_keys(self::INSULATION_LEVELS)));
        }
        $dia = self::number($options['diameter_in'] ?? 0.5, 'diameter_in');
        if (!in_array($dia, [0.5, 0.75, 1.0], true)) {
            throw new InvalidArgumentException('diameter_in must be 0.5, 0.75 or 1');
        }
        $wind = self::number($options['wind_mph'] ?? 0, 'wind_mph');
        if ($wind < 0 || $wind > 150) {
            throw new InvalidArgumentException('wind_mph must be between 0 and 150');
        }
        $dripping = (bool) $dripping;

        $breakdown = self::breakdown($temp, $hours, $loc, $mat, $ins, $dripping, $dia, $wind);
        $score = (int) max(0, min(100, array_sum($breakdown)));
        $band = self::band($score);
        $freeze = self::timeToFreeze($temp, $loc, $mat, $ins, $dripping, $dia, $wind);

        return [
            'inputs' => [
                'temp_f' => $temp,
                'duration_hours' => $hours,
                'location' => $loc,
                'material' => $mat,
                'insulation' => $ins,
                'dripping' => $dripping,
                'diameter_in' => $dia,
                'wind_mph' => $wind,
            ],
            'location_label' => self::LOCATIONS[$loc][2],
            'material_label' => self::MATERIALS[$mat][2],
            'insulation_label' => self::INSULATION_LEVELS[$ins][2],
            'risk_score' => $score,
            'risk_band' => $band,
            'score_breakdown' => $breakdown,
            'estimated_hours_to_freeze' => $freeze,
            'freeze_window' => self::freezeWindow($freeze, $hours),
            'prevention_steps' => self::steps($temp, $score, $loc, $ins, $dripping, $freeze, $hours),
            'disclaimer' => self::DISCLAIMER,
        ];
    }

    /**
     * Assess several pipes and report the highest risk.
     *
     * @param array<int, array<string, mixed>> $pipes each: name (optional), temp_f, duration_hours, location, material,
     *                                                insulated, dripping, insulation, diameter_in, wind_mph
     */
    public static function assessMany(array $pipes): array
    {
        if ($pipes === []) {
            throw new InvalidArgumentException('pipes must be a non-empty array');
        }
        $results = [];
        $i = 0;
        foreach ($pipes as $p) {
            $i++;
            if (!is_array($p)) {
                throw new InvalidArgumentException("pipe $i must be an object of inputs");
            }
            $name = (string) ($p['name'] ?? "Pipe $i");
            if (!isset($p['temp_f'])) {
                throw new InvalidArgumentException("$name: temp_f is required");
            }
            try {
                $results[] = ['name' => $name, 'assessment' => self::assess(
                    $p['temp_f'],
                    $p['duration_hours'] ?? 12.0,
                    (string) ($p['location'] ?? 'unheated_crawlspace'),
                    (string) ($p['material'] ?? 'copper'),
                    (bool) ($p['insulated'] ?? false),
                    (bool) ($p['dripping'] ?? false),
                    ['insulation' => $p['insulation'] ?? null, 'diameter_in' => $p['diameter_in'] ?? 0.5, 'wind_mph' => $p['wind_mph'] ?? 0]
                )];
            } catch (InvalidArgumentException $e) {
                throw new InvalidArgumentException("$name: " . $e->getMessage());
            }
        }
        $worst = $results[0];
        foreach ($results as $r) {
            if ($r['assessment']['risk_score'] > $worst['assessment']['risk_score']) {
                $worst = $r;
            }
        }
        return [
            'pipes' => $results,
            'highest_risk' => [
                'name' => $worst['name'],
                'risk_score' => $worst['assessment']['risk_score'],
                'risk_band' => $worst['assessment']['risk_band'],
            ],
            'disclaimer' => self::DISCLAIMER,
        ];
    }

    public static function formatReport(array $result): string
    {
        $out = [];
        if (isset($result['pipes'])) {
            $out[] = 'Pipe Freeze Risk Assessment - ' . count($result['pipes']) . ' pipes';
            foreach ($result['pipes'] as $p) {
                $a = $p['assessment'];
                $out[] = sprintf('  %-28s %3d/100  %-9s %s', $p['name'], $a['risk_score'], $a['risk_band'], $a['freeze_window']);
            }
            $h = $result['highest_risk'];
            $out[] = "Highest risk: {$h['name']} ({$h['risk_score']}/100, {$h['risk_band']})";
            $out[] = $result['disclaimer'];
            return implode(PHP_EOL, $out);
        }
        $i = $result['inputs'];
        $out[] = 'Pipe Freeze Risk Assessment';
        $out[] = sprintf(
            'Conditions: %s°F for %s h, %s, %s, %s%s',
            self::qty($i['temp_f']),
            self::qty($i['duration_hours']),
            $result['location_label'],
            $result['material_label'],
            $result['insulation_label'],
            $i['dripping'] ? ', faucet dripping' : ''
        );
        $out[] = "Risk score: {$result['risk_score']}/100 ({$result['risk_band']})";
        $parts = [];
        foreach ($result['score_breakdown'] as $k => $v) {
            $parts[] = str_replace('_', ' ', (string) $k) . ' ' . ($v >= 0 ? '+' : '') . $v;
        }
        $out[] = 'Breakdown:  ' . implode(', ', $parts);
        $out[] = 'Time to freeze: ' . $result['freeze_window'];
        $out[] = '';
        $out[] = 'Prevention steps:';
        foreach ($result['prevention_steps'] as $n => $s) {
            $out[] = '  ' . ($n + 1) . ". $s";
        }
        $out[] = '';
        $out[] = $result['disclaimer'];
        return implode(PHP_EOL, $out);
    }

    private static function breakdown(float $temp, float $hours, string $loc, string $mat, string $ins, bool $dripping, float $dia, float $wind): array
    {
        $tempScore = $temp <= 10 ? 48 : ($temp <= 20 ? 38 : ($temp <= 28 ? 24 : ($temp <= 32 ? 12 : 0)));
        $durScore = $hours >= 24 ? 18 : ($hours >= 8 ? 10 : 4);
        $diaScore = $dia === 0.5 ? 0 : ($dia === 0.75 ? -3 : -6);
        $windScore = self::windExposed($loc) ? ($wind >= 20 ? 6 : ($wind >= 10 ? 3 : 0)) : 0;
        return [
            'temperature' => $tempScore,
            'duration' => $durScore,
            'location' => self::LOCATIONS[$loc][0],
            'material' => self::MATERIALS[$mat][0],
            'diameter' => $diaScore,
            'wind' => $windScore,
            'insulation' => -self::INSULATION_LEVELS[$ins][0],
            'dripping' => $dripping ? -12 : 0,
        ];
    }

    private static function windExposed(string $loc): bool
    {
        return in_array($loc, ['unheated_crawlspace', 'unheated_garage', 'mobile_home_belly'], true);
    }

    private static function band(int $score): string
    {
        return $score >= 75 ? 'Critical' : ($score >= 50 ? 'High' : ($score >= 25 ? 'Moderate' : 'Low'));
    }

    private static function timeToFreeze(float $temp, string $loc, string $mat, string $ins, bool $dripping, float $dia, float $wind): ?float
    {
        $exposure = self::LOCATIONS[$loc][1];
        if (self::windExposed($loc) && $wind >= 15) {
            $exposure *= 1.1;
        }
        $exposure = min($exposure, 1.0);
        $ambient = 65.0 - $exposure * (65.0 - $temp);
        if ($ambient >= 32.0 || $ins === 'heat_cable') {
            return null;
        }
        $cooling = log((50.0 - $ambient) / (32.0 - $ambient));
        $latent = 144.0 / (32.0 - $ambient) * 0.35;
        $base = $cooling * 2.2 + $latent;
        $factor = self::MATERIALS[$mat][1] * self::INSULATION_LEVELS[$ins][1] * (($dia / 0.5) ** 1.6);
        if ($dripping) {
            $factor *= 1.6;
        }
        return round($base * $factor, 1);
    }

    private static function freezeWindow(?float $freeze, float $hours): string
    {
        if ($freeze === null) {
            return 'Not expected to freeze at this temperature';
        }
        if ($freeze <= $hours) {
            return 'May freeze after about ' . self::qty($freeze) . ' h, within this ' . self::qty($hours) . ' h cold snap';
        }
        return 'About ' . self::qty($freeze) . ' h to freeze, longer than this ' . self::qty($hours) . ' h cold snap';
    }

    private static function steps(float $temp, int $score, string $loc, string $ins, bool $dripping, ?float $freeze, float $hours): array
    {
        $s = [];
        if ($temp <= 32) {
            $s[] = 'Disconnect garden hoses and shut off and drain exterior faucets.';
        }
        if ($ins === 'none' && $loc !== 'interior_heated') {
            $s[] = 'Add foam pipe insulation (1/2 in or thicker) or UL-listed heat cable to exposed ' . strtolower(self::LOCATIONS[$loc][2]) . ' lines.';
        } elseif ($ins === 'foam_half_inch' && $score >= 75) {
            $s[] = 'Upgrade to 1 in foam sleeves or add heat cable on the most exposed sections.';
        }
        if (self::windExposed($loc) && $score >= 40) {
            $s[] = 'Seal crawl space vents, gaps and rim-joist openings that let wind reach the pipes.';
        }
        if ($score >= 50 && !$dripping) {
            $s[] = 'Let a slow drip run at the faucet farthest from the main on exposed lines.';
        }
        if ($score >= 40) {
            $s[] = 'Open vanity and sink cabinet doors and keep indoor heat at 55°F or higher.';
        }
        if ($loc === 'mobile_home_belly' && $score >= 40) {
            $s[] = "Keep the mobile home's underbelly skirt intact and check heat tape is plugged in.";
        }
        if ($score >= 25) {
            $s[] = 'Find your main water shutoff valve and make sure everyone in the home can turn it off.';
        }
        if ($freeze !== null && $freeze <= $hours && $score >= 50) {
            $s[] = 'Check exposed pipes during the cold snap; if a tap stops flowing, thaw gently with warm air, never an open flame.';
        }
        if ($s === []) {
            $s[] = 'Low freeze risk right now; keep watching overnight low forecasts.';
        }
        return $s;
    }

    private static function key(string $v): string
    {
        return str_replace('-', '_', strtolower(trim($v)));
    }

    private static function number(mixed $v, string $name): float
    {
        if (is_bool($v) || !is_numeric(is_string($v) ? trim($v) : $v)) {
            throw new InvalidArgumentException("$name must be a number");
        }
        $f = (float) $v;
        if (!is_finite($f)) {
            throw new InvalidArgumentException("$name must be a finite number");
        }
        return $f;
    }

    private static function qty(float $n): string
    {
        return $n == floor($n) ? (string) (int) $n : number_format($n, 1);
    }
}
