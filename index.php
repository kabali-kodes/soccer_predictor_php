<?php
/**
 * Soccer Predictor — Professional Landing Portal
 *
 * Central hub and navigation landing page for the Soccer Predictor system.
 * Provides direct access to all system tools, live metrics, and quick match prediction.
 */
declare(strict_types=1);

$dbOnline = false;
$matchCount = 7678;
$teamCount = 140;
$leagueCount = 5;
$latestDate = '2026-11-30';
$btAcc = 54.9;
$btBase = 44.6;
$btEdge = 10.2;
$btN = 587;
$btBrier = 0.569;
$btSeason = '2026-27';
$fixtureCount = 1156;
$upcomingFixtures = [];
$dbError = null;

try {
    require_once __DIR__ . '/src/Database.php';
    require_once __DIR__ . '/src/Ratings.php';
    require_once __DIR__ . '/src/PoissonModel.php';
    require_once __DIR__ . '/src/Predictor.php';
    require_once __DIR__ . '/src/History.php';
    require_once __DIR__ . '/src/Backtest.php';
    $pdo = Database::connection();
    $matchCount = (int) $pdo->query('SELECT COUNT(*) FROM matches')->fetchColumn();
    $teamCount = (int) $pdo->query('SELECT COUNT(*) FROM teams')->fetchColumn();
    $leagueCount = (int) $pdo->query('SELECT COUNT(DISTINCT league_code) FROM matches')->fetchColumn();
    $latestDate = $pdo->query('SELECT MAX(match_date) FROM matches')->fetchColumn() ?? '2026-11-30';
    $fixtureCount = (int) $pdo->query('SELECT COUNT(*) FROM fixtures')->fetchColumn();
    $upcomingFixtures = History::upcomingFixtures(null, null, 8);
    $btSeason = Backtest::DEFAULT_TEST_SEASON;
    $btMetrics = Backtest::score(Backtest::run($btSeason));
    if ($btMetrics !== null) {
        $btAcc = round($btMetrics['model_accuracy'] * 100, 1);
        $btBase = round($btMetrics['baseline_always_predict_home_win_accuracy'] * 100, 1);
        $btEdge = round(($btMetrics['model_accuracy'] - $btMetrics['baseline_always_predict_home_win_accuracy']) * 100, 1);
        $btN = (int) $btMetrics['n_test_matches'];
        $btBrier = round($btMetrics['model_brier_score'], 3);
    }
    $dbOnline = true;
} catch (Throwable $e) {
    $dbError = $e->getMessage();
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Soccer Predictor & Analytics — Intelligent Football Forecasting</title>
  <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>⚽</text></svg>" />

  <!-- Pre-compiled stylesheet -->
  <link rel="stylesheet" href="public/assets/tailwind.css" />

  <!-- Professional Custom Design System -->
  <style>
    :root {
      --pitch: #0d6935;
      --pitch-dark: #084d26;
      --pitch-light: #e8f5ed;
      --pitch-border: #a3d9b8;
      --ink: #0f172a;
      --ink-muted: #475569;
      --ink-subtle: #64748b;
      --border-color: #e2e8f0;
      --bg-page: #f8fafc;
      --bg-card: #ffffff;
      --shadow-sm: 0 1px 2px 0 rgba(15, 23, 42, 0.05);
      --shadow-md: 0 4px 6px -1px rgba(15, 23, 42, 0.07), 0 2px 4px -2px rgba(15, 23, 42, 0.05);
      --shadow-lg: 0 10px 15px -3px rgba(15, 23, 42, 0.08), 0 4px 6px -4px rgba(15, 23, 42, 0.04);
      --shadow-xl: 0 20px 25px -5px rgba(15, 23, 42, 0.1), 0 8px 10px -6px rgba(15, 23, 42, 0.04);
    }

    body {
      background-color: var(--bg-page);
      color: var(--ink);
      font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
      -webkit-font-smoothing: antialiased;
      line-height: 1.5;
      margin: 0;
      padding: 0;
    }

    /* Container constraints */
    .portal-container {
      max-width: 1140px;
      margin-left: auto;
      margin-right: auto;
      padding-left: 1.25rem;
      padding-right: 1.25rem;
    }

    /* Header Styling */
    .portal-header {
      backdrop-filter: blur(12px);
      -webkit-backdrop-filter: blur(12px);
      background-color: rgba(255, 255, 255, 0.95);
      border-bottom: 1px solid var(--border-color);
      position: sticky;
      top: 0;
      z-index: 50;
    }

    .nav-link {
      color: var(--ink-muted);
      font-size: 0.875rem;
      font-weight: 500;
      padding: 0.45rem 0.85rem;
      border-radius: 0.5rem;
      text-decoration: none;
      transition: all 0.15s ease;
      white-space: nowrap;
    }
    .nav-link:hover {
      color: var(--ink);
      background-color: #f1f5f9;
    }
    .nav-link.active {
      color: var(--ink);
      background-color: #f1f5f9;
      font-weight: 700;
    }

    /* Hero Banner */
    .hero-banner {
      background: linear-gradient(135deg, #052e16 0%, #0d6935 55%, #15803d 100%);
      color: #ffffff;
      padding-top: 3.5rem;
      padding-bottom: 4.5rem;
      position: relative;
      overflow: hidden;
    }
    .hero-banner::before {
      content: "";
      position: absolute;
      top: 0; left: 0; right: 0; bottom: 0;
      background: radial-gradient(circle at 85% 15%, rgba(255, 255, 255, 0.12) 0%, transparent 50%),
                  radial-gradient(circle at 15% 85%, rgba(0, 0, 0, 0.2) 0%, transparent 50%);
      pointer-events: none;
    }

    /* Stat Cards */
    .stat-card {
      background: #ffffff;
      border: 1px solid var(--border-color);
      border-radius: 1rem;
      padding: 1.25rem;
      text-align: center;
      box-shadow: var(--shadow-sm);
      position: relative;
      overflow: hidden;
      transition: transform 0.2s ease, box-shadow 0.2s ease;
    }
    .stat-card:hover {
      transform: translateY(-3px);
      box-shadow: var(--shadow-md);
    }
    .stat-card::before {
      content: "";
      position: absolute;
      top: 0; left: 0; right: 0;
      height: 4px;
      background: var(--card-accent, var(--pitch));
    }
    .stat-value {
      font-size: 2.25rem;
      font-weight: 800;
      line-height: 1.1;
      letter-spacing: -0.025em;
    }
    .stat-label {
      font-size: 0.75rem;
      font-weight: 700;
      color: var(--ink-subtle);
      text-transform: uppercase;
      letter-spacing: 0.05em;
      margin-top: 0.35rem;
    }
    .stat-subtext {
      font-size: 0.75rem;
      color: #94a3b8;
      margin-top: 0.25rem;
    }

    /* Hub Modules Grid */
    .module-card {
      background: #ffffff;
      border: 1px solid var(--border-color);
      border-radius: 1rem;
      padding: 1.75rem;
      display: flex;
      flex-direction: column;
      justify-content: space-between;
      text-decoration: none;
      color: inherit;
      box-shadow: var(--shadow-sm);
      transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
      position: relative;
      overflow: hidden;
    }
    .module-card:hover {
      transform: translateY(-4px);
      box-shadow: var(--shadow-xl);
      border-color: #cbd5e1;
    }
    .module-card::before {
      content: "";
      position: absolute;
      top: 0; left: 0; right: 0;
      height: 3px;
      background: var(--mod-color, var(--pitch));
      opacity: 0;
      transition: opacity 0.25s ease;
    }
    .module-card:hover::before {
      opacity: 1;
    }

    .icon-box {
      width: 3rem;
      height: 3rem;
      border-radius: 0.75rem;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 1.5rem;
      background-color: var(--icon-bg, #e8f5ed);
      border: 1px solid var(--icon-border, #a3d9b8);
      margin-bottom: 1.25rem;
      transition: transform 0.2s ease;
    }
    .module-card:hover .icon-box {
      transform: scale(1.08);
    }

    /* Input styling */
    .input-field {
      width: 100%;
      box-sizing: border-box;
      border: 1px solid #cbd5e1;
      border-radius: 0.5rem;
      padding: 0.625rem 0.875rem;
      font-size: 0.875rem;
      color: var(--ink);
      background-color: #ffffff;
      outline: none;
      transition: border-color 0.15s ease, box-shadow 0.15s ease;
    }
    .input-field:focus {
      border-color: var(--pitch);
      box-shadow: 0 0 0 3px rgba(13, 105, 53, 0.15);
    }

    /* Buttons */
    .btn-primary {
      background-color: var(--pitch);
      color: #ffffff;
      font-weight: 700;
      font-size: 0.875rem;
      padding: 0.75rem 1.25rem;
      border-radius: 0.5rem;
      border: none;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 0.5rem;
      cursor: pointer;
      text-decoration: none;
      transition: all 0.15s ease;
      box-shadow: 0 2px 4px rgba(13, 105, 53, 0.2);
    }
    .btn-primary:hover {
      background-color: var(--pitch-dark);
      box-shadow: 0 4px 8px rgba(13, 105, 53, 0.3);
    }

    .btn-hero-white {
      background-color: #ffffff;
      color: var(--pitch);
      font-weight: 700;
      font-size: 0.875rem;
      padding: 0.75rem 1.25rem;
      border-radius: 0.625rem;
      display: inline-flex;
      align-items: center;
      gap: 0.5rem;
      text-decoration: none;
      transition: all 0.15s ease;
      box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
    }
    .btn-hero-white:hover {
      background-color: #f8fafc;
      transform: translateY(-1px);
    }

    .btn-hero-translucent {
      background-color: rgba(255, 255, 255, 0.15);
      color: #ffffff;
      font-weight: 600;
      font-size: 0.875rem;
      padding: 0.75rem 1.25rem;
      border-radius: 0.625rem;
      border: 1px solid rgba(255, 255, 255, 0.3);
      display: inline-flex;
      align-items: center;
      gap: 0.5rem;
      text-decoration: none;
      transition: all 0.15s ease;
    }
    .btn-hero-translucent:hover {
      background-color: rgba(255, 255, 255, 0.25);
      border-color: rgba(255, 255, 255, 0.5);
    }

    /* Tag chips */
    .chip {
      background-color: #f1f5f9;
      color: #475569;
      font-size: 0.75rem;
      font-weight: 500;
      padding: 0.25rem 0.6rem;
      border-radius: 0.375rem;
      border: 1px solid #e2e8f0;
      text-decoration: none;
      display: inline-block;
      transition: all 0.15s ease;
    }
    .chip:hover {
      background-color: #e2e8f0;
      color: var(--ink);
    }

    /* League items */
    .league-card {
      background: #ffffff;
      border: 1px solid var(--border-color);
      border-radius: 0.875rem;
      padding: 1.25rem 1rem;
      text-align: center;
      text-decoration: none;
      color: inherit;
      transition: all 0.2s ease;
      box-shadow: var(--shadow-sm);
    }
    .league-card:hover {
      transform: translateY(-3px);
      border-color: var(--pitch);
      box-shadow: var(--shadow-md);
    }

    /* Clean Flex and Grid helper rules */
    .grid-modules {
      display: grid;
      grid-template-columns: repeat(3, 1fr);
      gap: 1.5rem;
    }
    @media (max-width: 992px) {
      .grid-modules {
        grid-template-columns: repeat(2, 1fr);
      }
    }
    @media (max-width: 640px) {
      .grid-modules {
        grid-template-columns: 1fr;
      }
    }

    .grid-leagues {
      display: grid;
      grid-template-columns: repeat(5, 1fr);
      gap: 1rem;
    }
    @media (max-width: 900px) {
      .grid-leagues {
        grid-template-columns: repeat(3, 1fr);
      }
    }
    @media (max-width: 550px) {
      .grid-leagues {
        grid-template-columns: repeat(2, 1fr);
      }
    }

    .grid-stats {
      display: grid;
      grid-template-columns: repeat(4, 1fr);
      gap: 1rem;
    }
    @media (max-width: 768px) {
      .grid-stats {
        grid-template-columns: repeat(2, 1fr);
      }
    }
  </style>
</head>
<body>

  <!-- TOP NAVIGATION BAR -->
  <header class="portal-header">
    <div class="portal-container py-3 flex items-center justify-between">
      <!-- Brand Logo -->
      <a href="index.php" class="flex items-center gap-3 no-underline">
        <span class="text-3xl filter drop-shadow">⚽</span>
        <div>
          <div class="flex items-center gap-2">
            <span class="text-lg font-bold text-slate-900 tracking-tight">Soccer Predictor</span>
            <span class="text-[10px] uppercase font-bold bg-green-100 text-green-800 px-2 py-0.5 rounded-full border border-green-200">v2.0 PHP</span>
          </div>
          <p class="text-xs text-slate-500 font-medium hidden sm:block">Dual-Engine Football Intelligence & Historical Analytics</p>
        </div>
      </a>

      <!-- Desktop Nav Items -->
      <nav class="hidden lg:flex items-center gap-1">
        <a href="index.php" class="nav-link active">Home</a>
        <a href="public/fixtures.php" class="nav-link">Fixtures</a>
        <a href="public/predict.php" class="nav-link">Predict</a>
        <a href="public/history.php" class="nav-link">Team History</a>
        <a href="public/h2h.php" class="nav-link">Head-to-Head</a>
        <a href="public/teams.php" class="nav-link">Browse Teams</a>
        <a href="public/accuracy.php" class="nav-link">Accuracy</a>
        <a href="public/status.php" class="nav-link">Status</a>
      </nav>

      <!-- App CTA Button -->
      <div class="flex items-center gap-2">
        <a href="public/index.html" class="btn-primary text-xs sm:text-sm py-2 px-3.5 no-underline">
          <span>Open Full App</span>
          <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
        </a>
      </div>
    </div>

    <!-- Mobile Sub-Navigation -->
    <div class="lg:hidden flex overflow-x-auto gap-1 px-4 py-2 bg-slate-50 border-t border-slate-200 text-xs font-medium">
      <a href="index.php" class="whitespace-nowrap px-3 py-1 rounded bg-slate-200 text-slate-900 font-bold no-underline">Home</a>
      <a href="public/fixtures.php" class="whitespace-nowrap px-3 py-1 rounded text-slate-600 no-underline">Fixtures</a>
      <a href="public/predict.php" class="whitespace-nowrap px-3 py-1 rounded text-slate-600 no-underline">Predict</a>
      <a href="public/history.php" class="whitespace-nowrap px-3 py-1 rounded text-slate-600 no-underline">History</a>
      <a href="public/h2h.php" class="whitespace-nowrap px-3 py-1 rounded text-slate-600 no-underline">H2H</a>
      <a href="public/teams.php" class="whitespace-nowrap px-3 py-1 rounded text-slate-600 no-underline">Teams</a>
      <a href="public/accuracy.php" class="whitespace-nowrap px-3 py-1 rounded text-slate-600 no-underline">Accuracy</a>
      <a href="public/status.php" class="whitespace-nowrap px-3 py-1 rounded text-slate-600 no-underline">Status</a>
    </div>
  </header>

  <!-- HERO SECTION -->
  <section class="hero-banner">
    <div class="portal-container relative z-10">
      <div class="flex flex-col lg:flex-row items-center justify-between gap-12">

        <!-- Left: Value Proposition -->
        <div class="max-w-xl space-y-5">
          <!-- Status Pill -->
          <div class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full bg-white/15 backdrop-blur-md border border-white/25 text-xs font-semibold text-green-100">
            <span class="w-2.5 h-2.5 rounded-full <?= $dbOnline ? 'bg-emerald-400 animate-pulse' : 'bg-amber-400' ?>"></span>
            <span><?= $dbOnline ? 'Database Operational • ' . number_format($matchCount) . ' Matches Indexed' : 'Database Offline' ?></span>
            <span class="opacity-60">•</span>
            <span>5 Major Leagues</span>
          </div>

          <!-- Main Title -->
          <h1 class="text-3xl sm:text-4xl lg:text-5xl font-extrabold tracking-tight leading-tight text-white m-0">
            Dual-Engine Football Match Prediction & Deep Analytics
          </h1>

          <!-- Subtitle -->
          <p class="text-green-50 text-base sm:text-lg leading-relaxed font-normal m-0">
            Combining <strong>Elo ratings</strong> for overall team class and a <strong>Poisson goal model</strong> for exact scorelines. Backtested transparently on real matches with no false guarantees.
          </p>

          <!-- Action Buttons -->
          <div class="flex flex-wrap gap-3 pt-2">
            <a href="public/fixtures.php" class="btn-hero-white">
              <span>📅 Upcoming Fixtures (<?= number_format($fixtureCount) ?>)</span>
            </a>
            <a href="public/predict.php" class="btn-hero-translucent">
              <span>🔮 Custom Predictor</span>
            </a>
            <a href="public/accuracy.php" class="btn-hero-translucent">
              <span>📊 Backtest Report (<?= $btAcc ?>%)</span>
            </a>
          </div>

          <!-- Trust Badges -->
          <div class="flex items-center gap-4 text-xs text-green-200/90 pt-2 flex-wrap">
            <span>🛡️ Strictly walk-forward tested</span>
            <span>•</span>
            <span>📈 Real historical fixtures</span>
            <span>•</span>
            <span>⚡ Zero false promises</span>
          </div>
        </div>

        <!-- Right: Floating Quick Match Launcher Card -->
        <div class="w-full lg:w-[380px] bg-white rounded-2xl p-6 shadow-2xl border border-slate-100 text-slate-800">
          <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100">
            <div class="flex items-center gap-2">
              <span class="text-lg">⚡</span>
              <h2 class="font-bold text-slate-900 text-base m-0">Quick Match Predictor</h2>
            </div>
            <span class="text-[11px] font-bold uppercase bg-green-100 text-green-800 px-2.5 py-0.5 rounded-full">Instant</span>
          </div>

          <form action="public/predict.php" method="GET" class="space-y-3.5">
            <div>
              <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1">Home Team</label>
              <input type="text" name="home" required placeholder="e.g. Arsenal, Real Madrid" value="Arsenal" list="teamsDatalist"
                class="input-field font-medium text-slate-800" />
            </div>

            <div class="flex items-center justify-center gap-2 text-xs text-slate-400 font-bold uppercase tracking-wider py-0.5">
              <span class="h-px bg-slate-200 flex-1"></span>
              <span>vs</span>
              <span class="h-px bg-slate-200 flex-1"></span>
            </div>

            <div>
              <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1">Away Team</label>
              <input type="text" name="away" required placeholder="e.g. Chelsea, Barcelona" value="Chelsea" list="teamsDatalist"
                class="input-field font-medium text-slate-800" />
            </div>

            <button type="submit" class="w-full btn-primary py-3 mt-1 font-bold shadow-md">
              <span>Calculate Prediction</span>
              <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
            </button>
          </form>
          <datalist id="teamsDatalist"></datalist>

          <!-- Featured Rivalries Shortcuts -->
          <div class="mt-4 pt-3 border-t border-slate-100">
            <span class="text-[11px] text-slate-400 font-bold uppercase tracking-wider block mb-2">Featured Rivalries:</span>
            <div class="flex flex-wrap gap-1.5">
              <a href="public/predict.php?home=Arsenal&away=Chelsea" class="chip">Arsenal vs Chelsea</a>
              <a href="public/predict.php?home=FC+Barcelona&away=Real+Madrid+CF" class="chip">El Clásico</a>
              <a href="public/predict.php?home=FC+Bayern+M%C3%BCnchen&away=Borussia+Dortmund" class="chip">Der Klassiker</a>
              <a href="public/predict.php?home=FC+Internazionale+Milano&away=AC+Milan" class="chip">Milan Derby</a>
            </div>
          </div>
        </div>

      </div>
    </div>
  </section>

  <!-- KEY METRICS TICKER BAR -->
  <section class="portal-container -mt-7 relative z-20">
    <div class="grid-stats">
      <div class="stat-card" style="--card-accent: #0d6935;">
        <div class="stat-value text-pitch"><?= number_format($matchCount) ?></div>
        <div class="stat-label">Historical Matches</div>
        <div class="stat-subtext">2022–23 to 2026–27 (live)</div>
      </div>

      <div class="stat-card" style="--card-accent: #2563eb;">
        <div class="stat-value text-slate-900"><?= number_format($teamCount) ?></div>
        <div class="stat-label">Clubs Indexed</div>
        <div class="stat-subtext">Across 5 European leagues</div>
      </div>

      <div class="stat-card" style="--card-accent: #7c3aed;">
        <div class="stat-value text-slate-900"><?= $leagueCount ?></div>
        <div class="stat-label">Elite Leagues</div>
        <div class="stat-subtext">England, Spain, Germany, Italy, France</div>
      </div>

      <div class="stat-card" style="--card-accent: #d97706;">
        <div class="stat-value text-amber-600"><?= $btAcc ?>%</div>
        <div class="stat-label">Backtest Accuracy (<?= htmlspecialchars($btSeason) ?>)</div>
        <div class="stat-subtext text-amber-700/80 font-medium">+<?= $btEdge ?>% over naive baseline</div>
      </div>
    </div>
  </section>

  <!-- MAIN SYSTEM NAVIGATION MODULES -->
  <main class="portal-container py-14 space-y-12">

    <?php if (!empty($upcomingFixtures)): ?>
      <!-- UPCOMING MATCH FIXTURES SPOTLIGHT -->
      <section class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 sm:p-7 space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-slate-100 pb-4">
          <div>
            <div class="text-[11px] font-bold uppercase tracking-wider text-pitch mb-1">Live Schedule • <?= number_format($fixtureCount) ?> Fixtures Remaining</div>
            <h2 class="text-xl sm:text-2xl font-extrabold text-slate-900 tracking-tight m-0">📅 Upcoming Match Fixtures</h2>
            <p class="text-xs sm:text-sm text-slate-500 m-0 mt-1">Click <strong>Predict</strong> on any upcoming fixture for an instant pop-up probability forecast.</p>
          </div>
          <a href="public/fixtures.php" class="btn-primary text-xs sm:text-sm no-underline self-start sm:self-auto">
            <span>View All <?= number_format($fixtureCount) ?> Fixtures</span>
            <span>&rarr;</span>
          </a>
        </div>

        <div class="grid sm:grid-cols-2 gap-3">
          <?php foreach ($upcomingFixtures as $uf): ?>
            <div class="flex items-center justify-between gap-3 p-3.5 rounded-xl bg-slate-50 border border-slate-200 hover:border-pitch/50 transition">
              <div class="min-w-0">
                <div class="text-[11px] font-semibold text-slate-400 flex items-center gap-1.5 flex-wrap">
                  <span class="text-pitch font-bold"><?= htmlspecialchars($uf['match_date']) ?></span>
                  <?php if (!empty($uf['match_time'])): ?>
                    <span>• <?= htmlspecialchars($uf['match_time']) ?></span>
                  <?php endif; ?>
                  <span>•</span>
                  <span class="truncate"><?= htmlspecialchars($uf['league_name']) ?></span>
                </div>
                <div class="text-sm font-bold text-slate-900 truncate mt-0.5">
                  <?= htmlspecialchars($uf['home_team']) ?>
                  <span class="text-slate-400 font-normal">vs</span>
                  <?= htmlspecialchars($uf['away_team']) ?>
                </div>
              </div>
              <button type="button"
                class="predict-popup-btn shrink-0 inline-flex items-center gap-1 bg-pitch hover:bg-pitch-dark text-white text-xs font-semibold px-3 py-2 rounded-lg shadow-sm transition cursor-pointer"
                data-home="<?= htmlspecialchars($uf['home_team']) ?>"
                data-away="<?= htmlspecialchars($uf['away_team']) ?>"
                data-date="<?= htmlspecialchars($uf['match_date']) ?>"
                data-time="<?= htmlspecialchars((string) ($uf['match_time'] ?? '')) ?>"
                data-league="<?= htmlspecialchars($uf['league_name']) ?>"
                data-round="<?= htmlspecialchars((string) ($uf['round_name'] ?? '')) ?>">
                <span>🔮</span>
                <span>Predict</span>
              </button>
            </div>
          <?php endforeach; ?>
        </div>
      </section>
    <?php endif; ?>

    <!-- Section Header -->
    <div class="border-b border-slate-200 pb-4 flex flex-col sm:flex-row sm:items-end justify-between gap-2">
      <div>
        <h2 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight m-0">System Modules & Features</h2>
        <p class="text-sm text-slate-500 m-0 mt-1">Access each forecasting and analytical tool directly from the hub below.</p>
      </div>
      <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider">6 Modules Available</span>
    </div>

    <!-- MODULE CARDS GRID -->
    <div class="grid-modules">

      <!-- MODULE 1: MATCH PREDICTOR -->
      <a href="public/predict.php" class="module-card group" style="--mod-color: #0d6935; --icon-bg: #e8f5ed; --icon-border: #a3d9b8;">
        <div>
          <div class="flex items-center justify-between mb-4">
            <div class="icon-box">🔮</div>
            <span class="text-xs font-bold uppercase bg-green-50 text-pitch px-2.5 py-1 rounded-full border border-green-200">Forecasting</span>
          </div>

          <h3 class="text-lg font-bold text-slate-900 mb-2 group-hover:text-pitch transition-colors flex items-center justify-between m-0">
            <span>Match Predictor</span>
            <span class="text-slate-400 group-hover:text-pitch transition-transform group-hover:translate-x-1">&rarr;</span>
          </h3>

          <p class="text-sm text-slate-600 leading-relaxed mb-4 mt-2">
            Dual-model probabilities for upcoming fixtures. Generates win/draw/loss splits, expected goals (xG), most likely exact scoreline, Both Teams To Score (BTTS), and Over/Under 2.5 goals.
          </p>
        </div>

        <div>
          <div class="flex flex-wrap gap-1.5 mb-4">
            <span class="chip">Elo Ratings</span>
            <span class="chip">Poisson xG</span>
            <span class="chip">Exact Score</span>
            <span class="chip">BTTS & O/U</span>
          </div>
          <div class="pt-3 border-t border-slate-100 flex items-center justify-between text-xs font-bold text-pitch">
            <span>Launch Predictor Engine</span>
            <span>&rarr;</span>
          </div>
        </div>
      </a>

      <!-- MODULE 2: TEAM HISTORY -->
      <a href="public/history.php" class="module-card group" style="--mod-color: #2563eb; --icon-bg: #eff6ff; --icon-border: #bfdbfe;">
        <div>
          <div class="flex items-center justify-between mb-4">
            <div class="icon-box">📜</div>
            <span class="text-xs font-bold uppercase bg-blue-50 text-blue-700 px-2.5 py-1 rounded-full border border-blue-200">Records</span>
          </div>

          <h3 class="text-lg font-bold text-slate-900 mb-2 group-hover:text-blue-700 transition-colors flex items-center justify-between m-0">
            <span>Team History & Form</span>
            <span class="text-slate-400 group-hover:text-blue-700 transition-transform group-hover:translate-x-1">&rarr;</span>
          </h3>

          <p class="text-sm text-slate-600 leading-relaxed mb-4 mt-2">
            Examine any club's complete historical record across all indexed seasons: all-time win/draw/loss records, goal difference tally, and chronological recent form guide.
          </p>
        </div>

        <div>
          <div class="flex flex-wrap gap-1.5 mb-4">
            <span class="chip">W / D / L Stats</span>
            <span class="chip">Goal Differential</span>
            <span class="chip">Form Timeline</span>
          </div>
          <div class="pt-3 border-t border-slate-100 flex items-center justify-between text-xs font-bold text-blue-700">
            <span>Search Club Records</span>
            <span>&rarr;</span>
          </div>
        </div>
      </a>

      <!-- MODULE 3: HEAD-TO-HEAD -->
      <a href="public/h2h.php" class="module-card group" style="--mod-color: #d97706; --icon-bg: #fffbeb; --icon-border: #fde68a;">
        <div>
          <div class="flex items-center justify-between mb-4">
            <div class="icon-box">🤝</div>
            <span class="text-xs font-bold uppercase bg-amber-50 text-amber-700 px-2.5 py-1 rounded-full border border-amber-200">Rivalries</span>
          </div>

          <h3 class="text-lg font-bold text-slate-900 mb-2 group-hover:text-amber-700 transition-colors flex items-center justify-between m-0">
            <span>Head-to-Head Battles</span>
            <span class="text-slate-400 group-hover:text-amber-700 transition-transform group-hover:translate-x-1">&rarr;</span>
          </h3>

          <p class="text-sm text-slate-600 leading-relaxed mb-4 mt-2">
            Direct clash history between any two opponents. Visualizes dominance percentage bar, every past meeting date, venue, scoreline, and mutual win distribution.
          </p>
        </div>

        <div>
          <div class="flex flex-wrap gap-1.5 mb-4">
            <span class="chip">Dominance Bar</span>
            <span class="chip">Clash Scores</span>
            <span class="chip">Meeting History</span>
          </div>
          <div class="pt-3 border-t border-slate-100 flex items-center justify-between text-xs font-bold text-amber-700">
            <span>Compare Rivals</span>
            <span>&rarr;</span>
          </div>
        </div>
      </a>

      <!-- MODULE 4: BROWSE TEAMS & LEAGUES -->
      <a href="public/teams.php" class="module-card group" style="--mod-color: #7c3aed; --icon-bg: #f5f3ff; --icon-border: #ddd6fe;">
        <div>
          <div class="flex items-center justify-between mb-4">
            <div class="icon-box">📋</div>
            <span class="text-xs font-bold uppercase bg-purple-50 text-purple-700 px-2.5 py-1 rounded-full border border-purple-200">Directory</span>
          </div>

          <h3 class="text-lg font-bold text-slate-900 mb-2 group-hover:text-purple-700 transition-colors flex items-center justify-between m-0">
            <span>Browse Teams & Leagues</span>
            <span class="text-slate-400 group-hover:text-purple-700 transition-transform group-hover:translate-x-1">&rarr;</span>
          </h3>

          <p class="text-sm text-slate-600 leading-relaxed mb-4 mt-2">
            Explore all 131 European clubs with stored match history. Filter by league (Premier League, La Liga, Bundesliga, Serie A, Ligue 1) or search by team name.
          </p>
        </div>

        <div>
          <div class="flex flex-wrap gap-1.5 mb-4">
            <span class="chip">131 Clubs</span>
            <span class="chip">5 Divisions</span>
            <span class="chip">Instant Search</span>
          </div>
          <div class="pt-3 border-t border-slate-100 flex items-center justify-between text-xs font-bold text-purple-700">
            <span>Open Clubs Directory</span>
            <span>&rarr;</span>
          </div>
        </div>
      </a>

      <!-- MODULE 5: MODEL ACCURACY & BACKTEST -->
      <a href="public/accuracy.php" class="module-card group" style="--mod-color: #0d6935; --icon-bg: #e8f5ed; --icon-border: #a3d9b8;">
        <div>
          <div class="flex items-center justify-between mb-4">
            <div class="icon-box">📊</div>
            <span class="text-xs font-bold uppercase bg-emerald-50 text-pitch px-2.5 py-1 rounded-full border border-emerald-200">Validation</span>
          </div>

          <h3 class="text-lg font-bold text-slate-900 mb-2 group-hover:text-pitch transition-colors flex items-center justify-between m-0">
            <span>Accuracy & Backtest Report</span>
            <span class="text-slate-400 group-hover:text-pitch transition-transform group-hover:translate-x-1">&rarr;</span>
          </h3>

          <p class="text-sm text-slate-600 leading-relaxed mb-4 mt-2">
            Walk-forward backtest evaluated strictly on <?= number_format($btN) ?> held-out <?= htmlspecialchars($btSeason) ?> matches. Real metrics reported: <?= $btAcc ?>% accuracy, Brier score (<?= number_format($btBrier, 3) ?>), log loss, and +<?= $btEdge ?>% edge over baseline.
          </p>
        </div>

        <div>
          <div class="flex flex-wrap gap-1.5 mb-4">
            <span class="chip">Walk-Forward Test</span>
            <span class="chip">Brier Score</span>
            <span class="chip"><?= number_format($btN) ?> Matches</span>
          </div>
          <div class="pt-3 border-t border-slate-100 flex items-center justify-between text-xs font-bold text-pitch">
            <span>Inspect Backtest Metrics</span>
            <span>&rarr;</span>
          </div>
        </div>
      </a>

      <!-- MODULE 6: SYSTEM STATUS & DIAGNOSTICS -->
      <a href="public/status.php" class="module-card group" style="--mod-color: #0284c7; --icon-bg: #f0f9ff; --icon-border: #bae6fd;">
        <div>
          <div class="flex items-center justify-between mb-4">
            <div class="icon-box">⚡</div>
            <span class="text-xs font-bold uppercase bg-sky-50 text-sky-700 px-2.5 py-1 rounded-full border border-sky-200">Diagnostics</span>
          </div>

          <h3 class="text-lg font-bold text-slate-900 mb-2 group-hover:text-sky-700 transition-colors flex items-center justify-between m-0">
            <span>System Status & Diagnostics</span>
            <span class="text-slate-400 group-hover:text-sky-700 transition-transform group-hover:translate-x-1">&rarr;</span>
          </h3>

          <p class="text-sm text-slate-600 leading-relaxed mb-4 mt-2">
            Operational dashboard verifying database connectivity, match counts by division, season files loaded, and interactive JSON API endpoint testing links.
          </p>
        </div>

        <div>
          <div class="flex flex-wrap gap-1.5 mb-4">
            <span class="chip">Database Health</span>
            <span class="chip">API Testing</span>
            <span class="chip">Season Breakdown</span>
          </div>
          <div class="pt-3 border-t border-slate-100 flex items-center justify-between text-xs font-bold text-sky-700">
            <span>View System Diagnostics</span>
            <span>&rarr;</span>
          </div>
        </div>
      </a>

    </div>

    <!-- SUPPORTED LEAGUES SHOWCASE -->
    <div class="bg-white rounded-2xl p-6 sm:p-8 border border-slate-200 shadow-sm space-y-6">
      <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-slate-100">
        <div>
          <h3 class="text-xl font-extrabold text-slate-900 m-0">Supported European Leagues</h3>
          <p class="text-xs text-slate-500 m-0 mt-1">Real completed fixtures from the 2022–23 through 2025–26 campaigns</p>
        </div>
        <a href="public/teams.php" class="text-xs font-bold text-pitch hover:underline flex items-center gap-1 no-underline">
          <span>View all 131 clubs</span>
          <span>&rarr;</span>
        </a>
      </div>

      <div class="grid-leagues">
        <a href="public/teams.php?league=en.1" class="league-card">
          <div class="text-3xl mb-1.5">🏴󠁧󠁢󠁥󠁮󠁧󠁿</div>
          <div class="font-bold text-sm text-slate-900">Premier League</div>
          <div class="text-xs text-slate-500 mt-0.5">England • en.1</div>
          <span class="text-[11px] text-pitch font-semibold mt-2.5 block">&rarr; Browse Clubs</span>
        </a>

        <a href="public/teams.php?league=es.1" class="league-card">
          <div class="text-3xl mb-1.5">🇪🇸</div>
          <div class="font-bold text-sm text-slate-900">La Liga</div>
          <div class="text-xs text-slate-500 mt-0.5">Spain • es.1</div>
          <span class="text-[11px] text-pitch font-semibold mt-2.5 block">&rarr; Browse Clubs</span>
        </a>

        <a href="public/teams.php?league=de.1" class="league-card">
          <div class="text-3xl mb-1.5">🇩🇪</div>
          <div class="font-bold text-sm text-slate-900">Bundesliga</div>
          <div class="text-xs text-slate-500 mt-0.5">Germany • de.1</div>
          <span class="text-[11px] text-pitch font-semibold mt-2.5 block">&rarr; Browse Clubs</span>
        </a>

        <a href="public/teams.php?league=it.1" class="league-card">
          <div class="text-3xl mb-1.5">🇮🇹</div>
          <div class="font-bold text-sm text-slate-900">Serie A</div>
          <div class="text-xs text-slate-500 mt-0.5">Italy • it.1</div>
          <span class="text-[11px] text-pitch font-semibold mt-2.5 block">&rarr; Browse Clubs</span>
        </a>

        <a href="public/teams.php?league=fr.1" class="league-card">
          <div class="text-3xl mb-1.5">🇫🇷</div>
          <div class="font-bold text-sm text-slate-900">Ligue 1</div>
          <div class="text-xs text-slate-500 mt-0.5">France • fr.1</div>
          <span class="text-[11px] text-pitch font-semibold mt-2.5 block">&rarr; Browse Clubs</span>
        </a>
      </div>
    </div>

    <!-- SCIENTIFIC RIGOR & ACCURACY BENCHMARK -->
    <div class="bg-white rounded-2xl p-6 sm:p-8 border border-slate-200 shadow-sm">
      <div class="flex flex-col lg:flex-row items-center justify-between gap-8">
        <!-- Left: Explanation -->
        <div class="space-y-3 max-w-xl">
          <div class="inline-flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-amber-700 bg-amber-50 px-2.5 py-1 rounded-md border border-amber-200">
            <span>💡</span>
            <span>Methodology & Honesty</span>
          </div>
          <h3 class="text-xl font-extrabold text-slate-900 m-0">The Science of Football Prediction</h3>
          <p class="text-xs sm:text-sm text-slate-600 leading-relaxed m-0">
            Football is affected by high irreducible randomness (deflections, early red cards, penalty decisions). Even the best commercial predictive models and bookmaker closing lines hover around <strong>50%–55% win/draw/loss accuracy</strong> over a full season.
          </p>
          <p class="text-xs sm:text-sm text-slate-600 leading-relaxed m-0">
            Our dual-model blends <strong>dynamic Elo ratings</strong> (overall strength + home advantage) with <strong>Poisson goal expectations</strong> weighted toward recent home and away scores, delivering an independently measured <strong><?= $btAcc ?>% win rate</strong> across <?= number_format($btN) ?> held-out <?= htmlspecialchars($btSeason) ?> fixtures (through <?= htmlspecialchars($latestDate) ?>).
          </p>
          <div class="pt-1">
            <a href="public/accuracy.php" class="text-xs font-bold text-pitch hover:underline inline-flex items-center gap-1 no-underline">
              <span>Read complete backtest methodology & calibration statistics</span>
              <span>&rarr;</span>
            </a>
          </div>
        </div>

        <!-- Right: Visual Comparison Bar Box -->
        <div class="w-full lg:w-80 bg-slate-50 rounded-xl p-5 border border-slate-200 space-y-4">
          <div class="text-xs font-bold uppercase tracking-wider text-slate-500 text-center">
            Walk-Forward Accuracy Comparison (<?= htmlspecialchars($btSeason) ?>)
          </div>

          <!-- Model Accuracy Bar -->
          <div>
            <div class="flex justify-between text-xs font-bold mb-1">
              <span class="text-pitch">Our Dual-Engine Model</span>
              <span class="text-pitch"><?= $btAcc ?>%</span>
            </div>
            <div class="w-full h-3 rounded-full bg-slate-200 overflow-hidden">
              <div class="h-full rounded-full bg-pitch" style="width: <?= $btAcc ?>%;"></div>
            </div>
          </div>

          <!-- Baseline Bar -->
          <div>
            <div class="flex justify-between text-xs font-bold mb-1">
              <span class="text-slate-600">Naive Home-Pick Baseline</span>
              <span class="text-slate-600"><?= $btBase ?>%</span>
            </div>
            <div class="w-full h-3 rounded-full bg-slate-200 overflow-hidden">
              <div class="h-full rounded-full bg-slate-400" style="width: <?= $btBase ?>%;"></div>
            </div>
          </div>

          <div class="pt-2 border-t border-slate-200 text-center">
            <span class="inline-block text-xs font-bold text-green-800 bg-green-100 px-3 py-1 rounded-full border border-green-200">
              +<?= $btEdge ?>% Measured Predictive Edge
            </span>
          </div>
        </div>
      </div>
    </div>

  </main>

  <!-- PROFESSIONAL FOOTER -->
  <footer class="bg-white border-t border-slate-200 mt-14 py-10 text-xs text-slate-500">
    <div class="portal-container space-y-6">
      <div class="flex flex-col md:flex-row items-center justify-between gap-4">
        <div class="flex items-center gap-2.5">
          <span class="text-2xl">⚽</span>
          <div>
            <span class="font-bold text-slate-800 text-sm">Soccer Predictor</span>
            <span class="text-slate-400 ml-1">— Statistical Football Prediction & Analytics</span>
          </div>
        </div>

        <div class="flex flex-wrap gap-4 text-xs font-medium">
          <a href="public/fixtures.php" class="text-slate-600 hover:text-pitch no-underline">Upcoming Fixtures</a>
          <a href="public/predict.php" class="text-slate-600 hover:text-pitch no-underline">Predict</a>
          <a href="public/history.php" class="text-slate-600 hover:text-pitch no-underline">History</a>
          <a href="public/h2h.php" class="text-slate-600 hover:text-pitch no-underline">Head-to-Head</a>
          <a href="public/teams.php" class="text-slate-600 hover:text-pitch no-underline">Teams Directory</a>
          <a href="public/accuracy.php" class="text-slate-600 hover:text-pitch no-underline">Accuracy Report</a>
          <a href="public/status.php" class="text-slate-600 hover:text-pitch no-underline">System Diagnostics</a>
          <a href="public/index.html" class="text-pitch font-semibold no-underline">Single-Page App</a>
        </div>
      </div>

      <div class="pt-6 border-t border-slate-100 flex flex-col sm:flex-row items-center justify-between gap-2 text-slate-400 text-[11px]">
        <div>
          Built with PHP 8.2+ (PDO), MySQL, Tailwind CSS & Vanilla JavaScript. Zero external runtime dependencies.
        </div>
        <div>
          Data source: <a href="https://github.com/openfootball/football.json" target="_blank" rel="noopener" class="underline hover:text-slate-600">openfootball/football.json</a>
        </div>
      </div>
    </div>
  </footer>

  <!-- Shared Prediction Popup & Autocomplete Helper -->
  <script src="public/assets/prediction-modal.js"></script>
  <script>
    fetch('public/api.php?action=teams')
      .then(r => r.json())
      .then(res => {
        if (!res.ok) return;
        const dl = document.getElementById('teamsDatalist');
        if (dl) {
          dl.innerHTML = res.data.map(team => `<option value="${team.replace(/"/g, '&quot;')}">`).join('');
        }
      })
      .catch(() => {});

    document.addEventListener('click', (e) => {
      const btn = e.target.closest('.predict-popup-btn');
      if (!btn || typeof window.openPredictionModal !== 'function') return;
      window.openPredictionModal(btn.dataset.home, btn.dataset.away, {
        date: btn.dataset.date,
        time: btn.dataset.time,
        league: btn.dataset.league,
        round: btn.dataset.round,
      });
    });
  </script>
</body>
</html>
