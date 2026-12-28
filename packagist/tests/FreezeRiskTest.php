<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/FreezeRiskCalculator.php';

use LakeStevensWater\PipeFreeze\FreezeRiskCalculator;

$passed = 0;
$failed = 0;
function check(string $name, bool $cond): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
    } else {
        $failed++;
        echo "FAIL: $name\n";
    }
}
function throwsInvalid(callable $fn): bool
{
    try {
        $fn();
    } catch (InvalidArgumentException $e) {
        return true;
    }
    return false;
}

$r = FreezeRiskCalculator::assess(15, 18, 'unheated_crawlspace', 'copper', false, false);
check('critical band', $r['risk_band'] === 'Critical');
check('critical score', $r['risk_score'] >= 75);

$edge = FreezeRiskCalculator::assess(19, 16);
check('edge example 90', $edge['risk_score'] === 90 && $edge['risk_band'] === 'Critical');
check('breakdown', $edge['score_breakdown'] === ['temperature' => 38, 'duration' => 10, 'location' => 28, 'material' => 14, 'diameter' => 0, 'wind' => 0, 'insulation' => 0, 'dripping' => 0]);
check('freeze hours', $edge['estimated_hours_to_freeze'] > 5 && $edge['estimated_hours_to_freeze'] < 20);

$low = FreezeRiskCalculator::assess(38, 6, 'interior_heated', 'pex', true);
check('low band', $low['risk_band'] === 'Low');
check('low no freeze', $low['estimated_hours_to_freeze'] === null);

$bare = FreezeRiskCalculator::assess(22, 12);
$foam = FreezeRiskCalculator::assess(22, 12, options: ['insulation' => 'foam-one-inch']);
$drip = FreezeRiskCalculator::assess(22, 12, dripping: true);
check('foam lowers score', $foam['risk_score'] === $bare['risk_score'] - 16);
check('drip lowers score', $drip['risk_score'] === $bare['risk_score'] - 12);
check('foam delays freeze', $foam['estimated_hours_to_freeze'] > $bare['estimated_hours_to_freeze']);
check('legacy insulated', FreezeRiskCalculator::assess(12, insulated: true)['risk_score'] === FreezeRiskCalculator::assess(12, options: ['insulation' => 'foam_half_inch'])['risk_score']);

check('colder sooner', FreezeRiskCalculator::assess(-5)['estimated_hours_to_freeze'] < FreezeRiskCalculator::assess(18)['estimated_hours_to_freeze']);
check('larger later', FreezeRiskCalculator::assess(-5, options: ['diameter_in' => 1])['estimated_hours_to_freeze'] > FreezeRiskCalculator::assess(-5)['estimated_hours_to_freeze']);
check('heat cable', FreezeRiskCalculator::assess(0, options: ['insulation' => 'heat_cable'])['estimated_hours_to_freeze'] === null);

$calm = FreezeRiskCalculator::assess(22, location: 'unheated_garage');
$windy = FreezeRiskCalculator::assess(22, location: 'unheated_garage', options: ['wind_mph' => 25]);
check('wind adds', $windy['risk_score'] === $calm['risk_score'] + 6);
check('attic wind ignored', FreezeRiskCalculator::assess(22, location: 'attic', options: ['wind_mph' => 25])['risk_score'] === FreezeRiskCalculator::assess(22, location: 'attic')['risk_score']);

$steps = FreezeRiskCalculator::assess(5, 30)['prevention_steps'];
check('steps hoses', str_contains(implode(' ', $steps), 'garden hoses'));
check('steps shutoff', str_contains(implode(' ', $steps), 'shutoff'));
check('low steps', count(FreezeRiskCalculator::assess(45, 2, 'interior_heated', 'pex', options: ['insulation' => 'foam_one_inch'])['prevention_steps']) === 1);

check('bad temp text', throwsInvalid(fn () => FreezeRiskCalculator::assess('cold')));
check('bad temp range', throwsInvalid(fn () => FreezeRiskCalculator::assess(-80)));
check('zero hours', throwsInvalid(fn () => FreezeRiskCalculator::assess(10, 0)));
check('bad location', throwsInvalid(fn () => FreezeRiskCalculator::assess(10, 12, 'roof')));
check('bad material', throwsInvalid(fn () => FreezeRiskCalculator::assess(10, 12, material: 'lead')));
check('bad insulation', throwsInvalid(fn () => FreezeRiskCalculator::assess(10, options: ['insulation' => 'wool'])));
check('bad diameter', throwsInvalid(fn () => FreezeRiskCalculator::assess(10, options: ['diameter_in' => 2])));
check('bad wind', throwsInvalid(fn () => FreezeRiskCalculator::assess(10, options: ['wind_mph' => -1])));
check('string inputs', FreezeRiskCalculator::assess('19', '16', 'Unheated-Crawlspace')['risk_score'] === 90);

$many = FreezeRiskCalculator::assessMany([
    ['name' => 'Crawl space', 'temp_f' => 15],
    ['name' => 'Kitchen', 'temp_f' => 15, 'location' => 'interior_heated', 'material' => 'pex'],
]);
check('highest risk', $many['highest_risk']['name'] === 'Crawl space');
check('many report', str_contains(FreezeRiskCalculator::formatReport($many), 'Kitchen'));
check('empty many', throwsInvalid(fn () => FreezeRiskCalculator::assessMany([])));
try {
    FreezeRiskCalculator::assessMany([['name' => 'Attic', 'temp_f' => 10, 'location' => 'moon']]);
    check('many error names pipe', false);
} catch (InvalidArgumentException $e) {
    check('many error names pipe', str_contains($e->getMessage(), 'Attic'));
}
check('report', str_contains(FreezeRiskCalculator::formatReport($edge), 'Risk score: 90/100 (Critical)'));

$bin = escapeshellarg(__DIR__ . '/../bin/pipe-freeze-risk');
$out = []; exec("php $bin --help", $out, $code);
check('cli help', $code === 0 && str_contains(implode("\n", $out), '--insulation'));
$out = []; exec("php $bin --temp 19 --hours 16 --json", $out, $code);
$json = json_decode(implode("\n", $out), true);
check('cli json', $code === 0 && ($json['risk_score'] ?? null) === 90);
$out = []; exec("php $bin 15 18 unheated_crawlspace copper 0 0 --json", $out, $code);
$json = json_decode(implode("\n", $out), true);
check('cli legacy positional', $code === 0 && ($json['risk_band'] ?? null) === 'Critical');
$out = []; exec("php $bin 15 18 unheated_crawlspace copper 1 0 --json", $out, $code);
$json = json_decode(implode("\n", $out), true);
check('cli legacy insulated', $code === 0 && ($json['inputs']['insulation'] ?? null) === 'foam_half_inch');
$tmp = tempnam(sys_get_temp_dir(), 'pipes');
file_put_contents($tmp, json_encode([['name' => 'Crawl space', 'temp_f' => 12], ['name' => 'Bath', 'temp_f' => 12, 'location' => 'interior_heated']]));
$out = []; exec("php $bin --pipes " . escapeshellarg($tmp), $out, $code);
check('cli pipes', $code === 0 && str_contains(implode("\n", $out), 'Highest risk: Crawl space'));
unlink($tmp);
$out = []; exec("php $bin --temp 10 --location roof 2>&1", $out, $code);
check('cli bad location', $code === 1 && str_contains(implode("\n", $out), 'Unsupported location'));
$out = []; exec("php $bin --hours 4 2>&1", $out, $code);
check('cli missing temp', $code === 1 && str_contains(implode("\n", $out), '--temp is required'));

echo "PHP FreezeRiskCalculator tests: $passed passed, $failed failed\n";
exit($failed === 0 ? 0 : 1);
