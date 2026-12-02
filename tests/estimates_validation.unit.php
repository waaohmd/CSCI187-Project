<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Domain.php';
require_once __DIR__ . '/php_test_helpers.php';

use CampusMarketplace\Domain\ValidationError;
use function CampusMarketplace\Domain\validateEstimates;

checkSame(['weight_lb' => null, 'duration_minutes' => null], validateEstimates([], 'help'), 'Estimates may be omitted');
checkSame(['weight_lb' => 0.01, 'duration_minutes' => 1], validateEstimates(['weight_lb' => '0.01', 'duration_minutes' => '1'], 'help'), 'Minimum values are accepted');
checkSame(['weight_lb' => 10000.0, 'duration_minutes' => 10080], validateEstimates(['weight_lb' => '10000', 'duration_minutes' => '10080'], 'help'), 'Maximum values are accepted');
checkSame(['weight_lb' => 12.5, 'duration_minutes' => null], validateEstimates(['weight_lb' => '12.5', 'duration_minutes' => '30'], 'listings'), 'Listings do not store a completion estimate');
foreach (['0', '-1', '10000.01', 'heavy'] as $weight) {
    expectException(fn () => validateEstimates(['weight_lb' => $weight], 'help'), ValidationError::class, 'Invalid weight must be rejected');
}
foreach (['0', '-1', '10081', '1.5', 'soon'] as $duration) {
    expectException(fn () => validateEstimates(['duration_minutes' => $duration], 'help'), ValidationError::class, 'Invalid duration must be rejected');
}
echo "Estimate validation unit tests passed.\n";
