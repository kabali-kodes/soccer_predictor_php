<?php
require __DIR__ . '/src/Database.php';
require __DIR__ . '/src/Ratings.php';
require __DIR__ . '/src/PoissonModel.php';
require __DIR__ . '/src/Predictor.php';
require __DIR__ . '/src/History.php';
require __DIR__ . '/src/Backtest.php';

echo "=== predict ===\n";
$p = Predictor::predictMatch('Arsenal', 'Chelsea');
print_r($p);

echo "\n=== history ===\n";
$h = History::teamHistory('Liverpool', 5);
print_r($h);

echo "\n=== h2h ===\n";
$h2h = History::headToHead('Barcelona', 'Real Madrid', 3);
print_r($h2h);

echo "\n=== fuzzy resolution ===\n";
foreach (['Arsenal', 'man utd', 'Barcelona', 'Espanyol', 'PSG', 'Bayern Munich'] as $q) {
    try {
        echo "$q -> " . Predictor::resolveTeamName($q) . "\n";
    } catch (Throwable $e) {
        echo "$q -> FAILED: " . $e->getMessage() . "\n";
    }
}

echo "\n=== backtest (this takes a few seconds) ===\n";
$start = microtime(true);
$results = Backtest::run();
$metrics = Backtest::score($results);
echo 'n=' . $metrics['n_test_matches'] . ' accuracy=' . round($metrics['model_accuracy'] * 100, 1) . '%'
    . ' baseline=' . round($metrics['baseline_always_predict_home_win_accuracy'] * 100, 1) . '%'
    . ' took ' . round(microtime(true) - $start, 2) . "s\n";
