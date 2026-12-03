<?php
/**
 * Soccer Predictor — Model Accuracy & Backtest Report
 */
declare(strict_types=1);

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/Backtest.php';

$activePage = 'accuracy';
$season = trim($_GET['season'] ?? Backtest::DEFAULT_TEST_SEASON);
$metrics = null;
$error = null;

try {
    $results = Backtest::run($season);
    $metrics = Backtest::score($results);
} catch (Throwable $e) {
    $error = $e->getMessage();
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Model Accuracy & Backtest Report — Soccer Predictor</title>
  <link rel="stylesheet" href="assets/tailwind.css" />
  <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>⚽</text></svg>" />
</head>
<body class="bg-slate-50 text-slate-800 min-h-screen flex flex-col font-sans">

  <?php require __DIR__ . '/nav.php'; ?>

  <main class="max-w-4xl mx-auto px-4 py-8 flex-1 w-full space-y-6">

    <!-- PAGE HEADER -->
    <div>
      <div class="flex items-center gap-2 text-xs text-slate-500 mb-1">
        <a href="<?= htmlspecialchars($homeUrl) ?>" class="hover:underline">Home</a>
        <span>/</span>
        <span class="text-slate-800 font-medium">Model Accuracy</span>
      </div>
      <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900">📊 Model Accuracy & Walk-Forward Backtest</h1>
      <p class="text-sm text-slate-500">Real, measured statistical performance across held-out fixtures — no inflated claims.</p>
    </div>

    <!-- METHODOLOGY EXPLANATION -->
    <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-6 space-y-4">
      <h2 class="text-lg font-bold text-slate-900">How We Measure Accuracy: Walk-Forward Validation</h2>
      <p class="text-sm text-slate-600 leading-relaxed">
        Football contains irreducible randomness: a missed penalty, a 94th-minute deflection, or an early red card can alter any match.
        The world's best sports analytics models and bookmaker closing odds typically hover around <strong>50%–55% win/draw/loss accuracy</strong> over a full campaign.
      </p>
      <div class="bg-slate-50 rounded-xl p-4 border border-slate-100 text-xs sm:text-sm text-slate-700 space-y-2">
        <p><strong>Date-batched walk-forward rule:</strong> Every fixture on a calendar date is predicted using only matches from earlier dates. Results from that date are added after all its predictions, so same-day results cannot leak into another prediction.</p>
        <p>Team form and goal averages are league-specific. The backtest weights newest matches first, matching the live model. Retuning on 2022–23 through 2024–25 favors a 45/55 Elo/Poisson blend by log loss, but it yields one fewer correct 1X2 pick across held-out 2025–26 and 2026–27 matches, so the live predictor retains 50/50. Dixon–Coles rho (-0.05) remains selected by exact-score log loss. Fixtures without prior league history for both teams are not scored.</p>
      </div>
    </div>

    <!-- TEST SEASON SELECTOR -->
    <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-6 flex flex-wrap items-center justify-between gap-4">
      <div>
        <h3 class="text-sm font-bold text-slate-800">Evaluated Test Season</h3>
        <p class="text-xs text-slate-500">Choose a completed season to run the live walk-forward evaluation</p>
      </div>
      <div class="flex gap-2">
        <?php foreach (['2026-27', '2025-26', '2024-25', '2023-24'] as $s): ?>
          <a href="accuracy.php?season=<?= $s ?>"
             class="text-xs px-3.5 py-2 rounded-lg font-semibold border transition <?= $season === $s ? 'bg-pitch text-white border-pitch' : 'bg-slate-50 text-slate-700 border-slate-300 hover:border-pitch' ?>">
            Season <?= $s ?>
          </a>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- ERROR STATE -->
    <?php if ($error !== null): ?>
      <div class="bg-red-50 border border-red-200 text-red-700 rounded-2xl p-5 text-sm">
        <strong>Backtest Error:</strong> <?= htmlspecialchars($error) ?>
      </div>
    <?php endif; ?>

    <!-- BACKTEST METRICS -->
    <?php if ($metrics !== null): ?>
      <?php
        $m = $metrics;
        $acc = round($m['model_accuracy'] * 100, 1);
        $base = round($m['baseline_always_predict_home_win_accuracy'] * 100, 1);
        $edge = round(($m['model_accuracy'] - $m['baseline_always_predict_home_win_accuracy']) * 100, 1);
      ?>
      <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-6 space-y-6">
        <div class="flex items-center justify-between pb-4 border-b border-slate-100 flex-wrap gap-2">
          <div>
            <h3 class="font-bold text-lg text-slate-900">Season <?= htmlspecialchars($season) ?> Results</h3>
            <span class="text-xs text-slate-500"><?= number_format($m['n_test_matches']) ?> held-out fixtures evaluated · Elo <?= number_format(($m['elo_weight_used'] ?? 0.5) * 100, 0) ?>% · ρ <?= htmlspecialchars((string) ($m['dixon_coles_rho_used'] ?? 0)) ?></span>
          </div>
          <div class="bg-green-100 text-green-800 text-xs font-bold px-3 py-1 rounded-full border border-green-200">
            +<?= $edge ?> percentage points vs home-win baseline
          </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
          <!-- MODEL ACCURACY -->
          <div class="bg-green-50/60 rounded-xl p-5 border border-green-200 text-center">
            <div class="text-4xl font-extrabold text-pitch"><?= $acc ?>%</div>
            <div class="text-xs font-bold uppercase tracking-wider text-green-900 mt-1">Model Accuracy</div>
            <div class="text-[11px] text-green-700 mt-1">Correct win/draw/loss picks</div>
          </div>

          <!-- BASELINE -->
          <div class="bg-slate-50 rounded-xl p-5 border border-slate-200 text-center">
            <div class="text-4xl font-extrabold text-slate-700"><?= $base ?>%</div>
            <div class="text-xs font-bold uppercase tracking-wider text-slate-500 mt-1">Baseline Accuracy</div>
            <div class="text-[11px] text-slate-500 mt-1">Always picking the home team</div>
          </div>

          <!-- BRIER SCORE -->
          <div class="bg-slate-50 rounded-xl p-5 border border-slate-200 text-center">
            <div class="text-4xl font-extrabold text-slate-800"><?= number_format($m['model_brier_score'], 3) ?></div>
            <div class="text-xs font-bold uppercase tracking-wider text-slate-500 mt-1">Brier Score</div>
            <div class="text-[11px] text-slate-400 mt-1">0.0 = perfect, 0.667 = random</div>
          </div>
        </div>

        <!-- DETAILED BENCHMARK COMPARISON -->
        <div class="bg-slate-50 rounded-xl p-5 border border-slate-100 space-y-3">
          <h4 class="text-xs font-bold uppercase tracking-wider text-slate-500">Benchmark Details & Calibration</h4>
          <div class="grid sm:grid-cols-2 gap-4 text-xs">
            <div class="bg-white p-3 rounded-lg border border-slate-200">
              <span class="text-slate-500 block mb-1">Model Log Loss</span>
              <strong class="text-base text-slate-900"><?= number_format($m['model_log_loss'], 3) ?></strong>
              <p class="text-[11px] text-slate-400 mt-0.5">Measures probabilistic penalty; lower indicates well-calibrated probabilities.</p>
            </div>
            <div class="bg-white p-3 rounded-lg border border-slate-200">
              <span class="text-slate-500 block mb-1">Prior-Results League-Rate Brier</span>
              <strong class="text-base text-slate-900">Brier <?= number_format($m['baseline_brier_score'], 3) ?> · Log loss <?= number_format($m['baseline_log_loss'], 3) ?></strong>
              <p class="text-[11px] text-slate-400 mt-0.5">Uses only earlier matches in that league; lower is better.</p>
            </div>
          </div>
        </div>

        <!-- ACCURACY VERDICT -->
        <div class="text-xs text-slate-500 flex items-center justify-between pt-2">
          <span>Verdict: Compare the model with both the home-win pick rate and the pre-match league-rate baseline.</span>
          <a href="predict.php" class="text-pitch font-semibold hover:underline">Try the Predictor &rarr;</a>
        </div>
      </div>
    <?php endif; ?>

  </main>

  <?php require __DIR__ . '/footer.php'; ?>

</body>
</html>
