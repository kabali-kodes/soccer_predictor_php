<?php
/**
 * Soccer Predictor — System Status & Health Diagnostics
 */
declare(strict_types=1);

require_once __DIR__ . '/../src/Database.php';

$activePage = 'status';
$dbOnline = false;
$stats = [];
$leaguesBreakdown = [];
$seasonsBreakdown = [];
$error = null;

try {
    $pdo = Database::connection();
    $dbOnline = true;

    // Overview numbers
    $totalMatches = (int) $pdo->query('SELECT COUNT(*) FROM matches')->fetchColumn();
    $totalTeams = (int) $pdo->query('SELECT COUNT(*) FROM teams')->fetchColumn();

    // League breakdown
    $leaguesBreakdown = $pdo->query(
        'SELECT league_code, league_name, COUNT(*) as match_count,
                MIN(match_date) as earliest_match, MAX(match_date) as latest_match
         FROM matches
         GROUP BY league_code, league_name
         ORDER BY match_count DESC'
    )->fetchAll();

    // Season breakdown
    $seasonsBreakdown = $pdo->query(
        'SELECT season, COUNT(*) as match_count, COUNT(DISTINCT league_code) as leagues_count
         FROM matches
         GROUP BY season
         ORDER BY season DESC'
    )->fetchAll();

    $stats = [
        'total_matches' => $totalMatches,
        'total_teams' => $totalTeams,
        'php_version' => PHP_VERSION,
        'server_software' => $_SERVER['SERVER_SOFTWARE'] ?? 'PHP CLI Server',
        'database_driver' => $pdo->getAttribute(PDO::ATTR_DRIVER_NAME),
        'server_time' => date('Y-m-d H:i:s T'),
    ];
} catch (Throwable $e) {
    $error = $e->getMessage();
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>System Status & Diagnostics — Soccer Predictor</title>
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
        <span class="text-slate-800 font-medium">System Status</span>
      </div>
      <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900">⚡ System Status & Diagnostics</h1>
      <p class="text-sm text-slate-500">Live operational diagnostics, database metrics, and API health testing.</p>
    </div>

    <!-- HEALTH BADGE CARD -->
    <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-6 flex items-center justify-between flex-wrap gap-4">
      <div class="flex items-center gap-3">
        <div class="w-12 h-12 rounded-xl <?= $dbOnline ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700' ?> flex items-center justify-center text-2xl font-bold">
          <?= $dbOnline ? '✓' : '✗' ?>
        </div>
        <div>
          <h2 class="text-lg font-bold text-slate-900">
            <?= $dbOnline ? 'All Systems Operational' : 'Database Connection Issue' ?>
          </h2>
          <p class="text-xs text-slate-500">
            <?= $dbOnline ? 'MySQL connection verified and historical datasets loaded.' : htmlspecialchars($error ?? 'Unknown error') ?>
          </p>
        </div>
      </div>
      <div class="flex items-center gap-2">
        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold <?= $dbOnline ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800' ?>">
          <span class="w-2 h-2 rounded-full <?= $dbOnline ? 'bg-green-500 animate-pulse' : 'bg-red-500' ?>"></span>
          <?= $dbOnline ? 'Online' : 'Degraded' ?>
        </span>
      </div>
    </div>

    <?php if ($dbOnline): ?>
      <!-- SERVER ENVIRONMENT & COUNTERS -->
      <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
        <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-sm text-center">
          <div class="text-2xl sm:text-3xl font-extrabold text-pitch"><?= number_format($stats['total_matches']) ?></div>
          <div class="text-xs text-slate-500 font-semibold uppercase mt-1">Total Matches</div>
        </div>
        <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-sm text-center">
          <div class="text-2xl sm:text-3xl font-extrabold text-slate-900"><?= number_format($stats['total_teams']) ?></div>
          <div class="text-xs text-slate-500 font-semibold uppercase mt-1">Total Clubs</div>
        </div>
        <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-sm text-center">
          <div class="text-2xl sm:text-3xl font-extrabold text-slate-900"><?= count($leaguesBreakdown) ?></div>
          <div class="text-xs text-slate-500 font-semibold uppercase mt-1">Active Leagues</div>
        </div>
        <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-sm text-center">
          <div class="text-2xl sm:text-3xl font-extrabold text-blue-600"><?= count($seasonsBreakdown) ?></div>
          <div class="text-xs text-slate-500 font-semibold uppercase mt-1">Seasons (22-27)</div>
        </div>
      </div>

      <!-- LEAGUES BREAKDOWN TABLE -->
      <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-6 space-y-4">
        <h3 class="text-base font-bold text-slate-900">Matches Per League</h3>
        <div class="overflow-x-auto">
          <table class="w-full text-sm">
            <thead>
              <tr class="text-left text-xs text-slate-400 border-b border-slate-200">
                <th class="py-2 pr-3 font-medium">League</th>
                <th class="py-2 pr-3 font-medium">Code</th>
                <th class="py-2 pr-3 font-medium">Matches</th>
                <th class="py-2 pr-3 font-medium">Date Range</th>
                <th class="py-2 font-medium">Action</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($leaguesBreakdown as $l): ?>
                <tr class="border-b border-slate-100 last:border-0 hover:bg-slate-50/50">
                  <td class="py-2.5 pr-3 font-semibold text-slate-800"><?= htmlspecialchars($l['league_name']) ?></td>
                  <td class="py-2.5 pr-3 font-mono text-xs text-slate-500"><?= htmlspecialchars($l['league_code']) ?></td>
                  <td class="py-2.5 pr-3 font-semibold text-pitch"><?= number_format((int)$l['match_count']) ?></td>
                  <td class="py-2.5 pr-3 text-xs text-slate-500"><?= htmlspecialchars($l['earliest_match']) ?> to <?= htmlspecialchars($l['latest_match']) ?></td>
                  <td class="py-2.5">
                    <a href="teams.php?league=<?= urlencode($l['league_code']) ?>" class="text-xs text-pitch hover:underline font-semibold">View Clubs &rarr;</a>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>

      <!-- SEASONS BREAKDOWN TABLE -->
      <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-6 space-y-4">
        <h3 class="text-base font-bold text-slate-900">Matches Per Season</h3>
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
          <?php foreach ($seasonsBreakdown as $s): ?>
            <div class="bg-slate-50 p-4 rounded-xl border border-slate-200 text-center">
              <div class="text-xs font-bold text-slate-400 uppercase">Season</div>
              <div class="text-lg font-extrabold text-slate-900 mt-0.5"><?= htmlspecialchars($s['season']) ?></div>
              <div class="text-xs text-slate-600 mt-1"><?= number_format((int)$s['match_count']) ?> matches</div>
              <div class="text-[11px] text-slate-400"><?= $s['leagues_count'] ?> leagues</div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- JSON API ENDPOINTS TESTER -->
      <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-6 space-y-4">
        <h3 class="text-base font-bold text-slate-900">API Endpoint Diagnostic Links</h3>
        <p class="text-xs text-slate-500">Test live JSON responses generated by <code>api.php</code> directly in your browser:</p>
        <div class="grid sm:grid-cols-2 gap-2 text-xs font-mono">
          <a href="api.php?action=teams" target="_blank" class="p-2.5 rounded-lg border border-slate-200 hover:bg-slate-50 text-pitch flex items-center justify-between">
            <span>api.php?action=teams</span>
            <span class="text-slate-400 font-sans text-[11px]">List Clubs &rarr;</span>
          </a>
          <a href="api.php?action=leagues" target="_blank" class="p-2.5 rounded-lg border border-slate-200 hover:bg-slate-50 text-pitch flex items-center justify-between">
            <span>api.php?action=leagues</span>
            <span class="text-slate-400 font-sans text-[11px]">List Leagues &rarr;</span>
          </a>
          <a href="api.php?action=predict&home=Arsenal&away=Chelsea" target="_blank" class="p-2.5 rounded-lg border border-slate-200 hover:bg-slate-50 text-pitch flex items-center justify-between">
            <span>api.php?action=predict&...</span>
            <span class="text-slate-400 font-sans text-[11px]">Predict Match &rarr;</span>
          </a>
          <a href="api.php?action=history&team=Liverpool&last=5" target="_blank" class="p-2.5 rounded-lg border border-slate-200 hover:bg-slate-50 text-pitch flex items-center justify-between">
            <span>api.php?action=history&...</span>
            <span class="text-slate-400 font-sans text-[11px]">Team History &rarr;</span>
          </a>
          <a href="api.php?action=h2h&team_a=Barcelona&team_b=Real+Madrid" target="_blank" class="p-2.5 rounded-lg border border-slate-200 hover:bg-slate-50 text-pitch flex items-center justify-between">
            <span>api.php?action=h2h&...</span>
            <span class="text-slate-400 font-sans text-[11px]">Head-to-Head &rarr;</span>
          </a>
          <a href="api.php?action=backtest" target="_blank" class="p-2.5 rounded-lg border border-slate-200 hover:bg-slate-50 text-pitch flex items-center justify-between">
            <span>api.php?action=backtest</span>
            <span class="text-slate-400 font-sans text-[11px]">Backtest Metrics &rarr;</span>
          </a>
        </div>
      </div>
    <?php endif; ?>

  </main>

  <?php require __DIR__ . '/footer.php'; ?>

</body>
</html>
