<?php
/**
 * Soccer Predictor — Dedicated Match Prediction Page
 */
declare(strict_types=1);

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/Ratings.php';
require_once __DIR__ . '/../src/PoissonModel.php';
require_once __DIR__ . '/../src/Predictor.php';

$activePage = 'predict';
$homeInput = trim($_GET['home'] ?? '');
$awayInput = trim($_GET['away'] ?? '');
$prediction = null;
$error = null;

if ($homeInput !== '' && $awayInput !== '') {
    try {
        $prediction = Predictor::predictMatch($homeInput, $awayInput);
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Match Predictor — Soccer Predictor</title>
  <link rel="stylesheet" href="assets/tailwind.css" />
  <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>⚽</text></svg>" />
  <style>
    .prob-bar-track { background: #e5e7eb; }
    .prob-bar-fill { transition: width 500ms ease; }
  </style>
</head>
<body class="bg-slate-50 text-slate-800 min-h-screen flex flex-col font-sans">

  <?php require __DIR__ . '/nav.php'; ?>

  <!-- HONESTY ALERT -->
  <div class="bg-amber-50 border-b border-amber-200">
    <div class="max-w-6xl mx-auto px-4 py-2 text-xs sm:text-sm text-amber-800 flex items-center justify-between gap-2">
      <div class="flex items-center gap-2">
        <span>⚠️</span>
        <span>Football outcomes have real randomness. Our models output true probabilities, not guarantees.</span>
      </div>
      <a href="accuracy.php" class="underline font-semibold hover:text-amber-900 whitespace-nowrap">View Backtest</a>
    </div>
  </div>

  <main class="max-w-4xl mx-auto px-4 py-8 flex-1 w-full space-y-6">

    <!-- PAGE HEADER -->
    <div>
      <div class="flex items-center gap-2 text-xs text-slate-500 mb-1">
        <a href="<?= htmlspecialchars($homeUrl) ?>" class="hover:underline">Home</a>
        <span>/</span>
        <span class="text-slate-800 font-medium">Match Predictor</span>
      </div>
      <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900">🔮 Predict Upcoming Match</h1>
      <p class="text-sm text-slate-500">Calculate blended Elo and Poisson scoreline odds for any fixture across 5 top leagues.</p>
    </div>

    <!-- PREDICTION FORM -->
    <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-6">
      <form action="predict.php" method="GET" class="grid sm:grid-cols-[1fr_auto_1fr_auto] gap-3 items-end">
        <div class="relative">
          <label class="block text-xs font-semibold text-slate-600 mb-1">Home Team</label>
          <input list="teamList" name="home" required placeholder="e.g. Arsenal, Real Madrid, Bayern" value="<?= htmlspecialchars($homeInput ?: 'Arsenal') ?>"
            class="w-full rounded-lg border border-slate-300 px-3 py-2.5 focus:outline-none focus:ring-2 focus:ring-pitch focus:border-pitch text-sm" />
        </div>

        <div class="hidden sm:flex items-center justify-center text-slate-400 pb-2.5 font-bold uppercase text-xs">vs</div>

        <div class="relative">
          <label class="block text-xs font-semibold text-slate-600 mb-1">Away Team</label>
          <input list="teamList" name="away" required placeholder="e.g. Chelsea, Barcelona, Dortmund" value="<?= htmlspecialchars($awayInput ?: 'Chelsea') ?>"
            class="w-full rounded-lg border border-slate-300 px-3 py-2.5 focus:outline-none focus:ring-2 focus:ring-pitch focus:border-pitch text-sm" />
        </div>

        <button type="submit" class="bg-pitch hover:bg-pitch-dark text-white font-semibold rounded-lg px-6 py-2.5 shadow transition text-sm flex items-center justify-center gap-2">
          <span>Predict</span>
          <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
        </button>
      </form>
      <datalist id="teamList"></datalist>

      <!-- Quick match picks -->
      <div class="mt-4 pt-3 border-t border-slate-100 flex flex-wrap items-center gap-2 text-xs">
        <span class="text-slate-400 font-medium">Quick Matches:</span>
        <a href="predict.php?home=Arsenal&away=Chelsea" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-2.5 py-1 rounded-md transition">Arsenal vs Chelsea</a>
        <a href="predict.php?home=FC+Barcelona&away=Real+Madrid+CF" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-2.5 py-1 rounded-md transition">Barcelona vs Real Madrid</a>
        <a href="predict.php?home=Liverpool+FC&away=Manchester+City+FC" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-2.5 py-1 rounded-md transition">Liverpool vs Man City</a>
        <a href="predict.php?home=FC+Bayern+M%C3%BCnchen&away=Borussia+Dortmund" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-2.5 py-1 rounded-md transition">Bayern vs Dortmund</a>
      </div>
    </div>

    <!-- ERROR STATE -->
    <?php if ($error !== null): ?>
      <div class="bg-red-50 border border-red-200 text-red-700 rounded-2xl p-5 text-sm">
        <strong>Prediction Error:</strong> <?= htmlspecialchars($error) ?>
      </div>
    <?php endif; ?>

    <!-- PREDICTION RESULTS -->
    <?php if ($prediction !== null): ?>
      <?php
        $p = $prediction;
        $labels = [
            'home_win' => "{$p['home_team']} win",
            'draw' => 'Draw',
            'away_win' => "{$p['away_team']} win",
        ];
        $pct = fn ($v) => round($v * 100, 1) . '%';
        [$msHome, $msAway] = $p['most_likely_scoreline'];
      ?>
      <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-6 space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between pb-4 border-b border-slate-100 gap-2">
          <div>
            <h2 class="text-xl sm:text-2xl font-extrabold text-slate-900">
              <?= htmlspecialchars($p['home_team']) ?>
              <span class="text-slate-400 font-normal text-lg">vs</span>
              <?= htmlspecialchars($p['away_team']) ?>
            </h2>
            <p class="text-xs text-slate-500">Predicted outcome based on chronological match history & goal models</p>
          </div>
          <div class="flex items-center gap-2">
            <span class="text-xs bg-slate-100 text-slate-600 rounded-full px-3 py-1 font-mono font-medium">
              Elo: <?= $p['elo_ratings'][$p['home_team']] ?> vs <?= $p['elo_ratings'][$p['away_team']] ?>
            </span>
            <a href="h2h.php?team_a=<?= urlencode($p['home_team']) ?>&team_b=<?= urlencode($p['away_team']) ?>"
               class="text-xs text-pitch hover:underline font-semibold bg-green-50 border border-green-200 px-3 py-1 rounded-full">
              H2H Record &rarr;
            </a>
          </div>
        </div>

        <div class="grid md:grid-cols-2 gap-6">
          <!-- PROBABILITIES -->
          <div class="space-y-4">
            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-400">Blended Model Probabilities</h3>

            <!-- HOME WIN -->
            <div>
              <div class="flex justify-between text-sm mb-1 font-medium">
                <span class="text-slate-700"><?= htmlspecialchars($labels['home_win']) ?></span>
                <span class="font-bold text-pitch"><?= $pct($p['blended_probs']['home_win']) ?></span>
              </div>
              <div class="w-full h-3 rounded-full prob-bar-track overflow-hidden">
                <div class="h-full rounded-full prob-bar-fill bg-pitch" style="width: <?= $pct($p['blended_probs']['home_win']) ?>"></div>
              </div>
            </div>

            <!-- DRAW -->
            <div>
              <div class="flex justify-between text-sm mb-1 font-medium">
                <span class="text-slate-700">Draw</span>
                <span class="font-bold text-amber-500"><?= $pct($p['blended_probs']['draw']) ?></span>
              </div>
              <div class="w-full h-3 rounded-full prob-bar-track overflow-hidden">
                <div class="h-full rounded-full prob-bar-fill bg-amber-400" style="width: <?= $pct($p['blended_probs']['draw']) ?>"></div>
              </div>
            </div>

            <!-- AWAY WIN -->
            <div>
              <div class="flex justify-between text-sm mb-1 font-medium">
                <span class="text-slate-700"><?= htmlspecialchars($labels['away_win']) ?></span>
                <span class="font-bold text-sky-600"><?= $pct($p['blended_probs']['away_win']) ?></span>
              </div>
              <div class="w-full h-3 rounded-full prob-bar-track overflow-hidden">
                <div class="h-full rounded-full prob-bar-fill bg-sky-500" style="width: <?= $pct($p['blended_probs']['away_win']) ?>"></div>
              </div>
            </div>

            <p class="text-xs text-slate-400 leading-relaxed pt-2">
              Blends Elo win/draw/loss dynamics with Poisson goal expectation. Reflects genuine odds, not a guarantee.
            </p>
          </div>

          <!-- SCORELINE OUTLOOK -->
          <div class="bg-slate-50 rounded-xl p-5 border border-slate-100 flex flex-col justify-between">
            <div>
              <h3 class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-3">Scoreline & Goal Outlook</h3>
              <div class="text-center py-2 mb-4">
                <div class="text-4xl font-extrabold text-slate-900 tracking-tight"><?= $msHome ?> - <?= $msAway ?></div>
                <div class="text-xs text-slate-500 mt-1">
                  Most likely exact scoreline (<strong><?= $pct($p['most_likely_scoreline_prob']) ?></strong> single-score probability)
                </div>
              </div>

              <div class="grid grid-cols-2 gap-3 text-sm">
                <div class="bg-white rounded-lg p-3 text-center border border-slate-200">
                  <div class="text-slate-400 text-xs mb-0.5">Expected Goals (xG)</div>
                  <div class="font-bold text-slate-800"><?= $p['expected_goals']['home'] ?> - <?= $p['expected_goals']['away'] ?></div>
                </div>
                <div class="bg-white rounded-lg p-3 text-center border border-slate-200">
                  <div class="text-slate-400 text-xs mb-0.5">Both Teams to Score</div>
                  <div class="font-bold text-slate-800"><?= $pct($p['btts_yes_prob']) ?></div>
                </div>
                <div class="bg-white rounded-lg p-3 text-center border border-slate-200 col-span-2">
                  <div class="text-slate-400 text-xs mb-0.5">Over 2.5 Total Goals</div>
                  <div class="font-bold text-slate-800"><?= $pct($p['over_2_5_goals_prob']) ?></div>
                </div>
              </div>
            </div>

            <div class="mt-4 pt-3 border-t border-slate-200 text-xs text-slate-500">
              Model Favorite: <strong class="text-slate-800"><?= htmlspecialchars($labels[$p['favorite']]) ?></strong> (<?= $pct($p['favorite_prob']) ?> confidence).
            </div>
          </div>
        </div>

        <!-- QUICK LINKS -->
        <div class="pt-4 border-t border-slate-100 flex flex-wrap items-center justify-between gap-3 text-xs">
          <div class="flex items-center gap-2">
            <span class="text-slate-500">Drill down:</span>
            <a href="history.php?team=<?= urlencode($p['home_team']) ?>" class="text-pitch hover:underline font-semibold"><?= htmlspecialchars($p['home_team']) ?> History</a>
            <span>•</span>
            <a href="history.php?team=<?= urlencode($p['away_team']) ?>" class="text-pitch hover:underline font-semibold"><?= htmlspecialchars($p['away_team']) ?> History</a>
          </div>
          <a href="accuracy.php" class="text-slate-500 hover:text-slate-700">Check model validation accuracy &rarr;</a>
        </div>
      </div>
    <?php endif; ?>

  </main>

  <?php require __DIR__ . '/footer.php'; ?>

  <script>
    // Load datalist of team names for autocomplete
    fetch('api.php?action=teams')
      .then(r => r.json())
      .then(json => {
        if (!json.ok) return;
        const dl = document.getElementById('teamList');
        dl.innerHTML = json.data.map(n => `<option value="${n.replace(/"/g, '&quot;')}">`).join('');
      })
      .catch(() => {});
  </script>
</body>
</html>
