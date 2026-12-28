<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/FreezeRiskCalculator.php';
use LakeStevensWater\PipeFreeze\FreezeRiskCalculator;
$r = FreezeRiskCalculator::assess(15, 18, 'unheated_crawlspace', 'copper', false, false);
assert($r['risk_band'] === 'Critical');
assert($r['risk_score'] >= 75);
echo "OK\n";
