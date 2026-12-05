<?php
/**
 * Soccer Predictor — All Upcoming Match Fixtures with Pop-Up Predictions
 */
declare(strict_types=1);

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/Ratings.php';
require_once __DIR__ . '/../src/PoissonModel.php';
require_once __DIR__ . '/../src/Predictor.php';
require_once __DIR__ . '/../src/History.php';

$activePage = 'fixtures';
$selectedLeague = trim($_GET['league'] ?? '');
$teamFilter = trim($_GET['team'] ?? '');
$error = null;
$fixtures = [];
$leagues = [];
$latestMatchDate = 'N/A';

try {
    $pdo = Database::connection();
    $latestMatchDate = (string) ($pdo->query('SELECT MAX(match_date) FROM matches')->fetchColumn() ?: 'N/A');
    $leagues = $pdo->query(
        'SELECT league_code, league_name, COUNT(*) AS fixture_count
         FROM fixtures
         GROUP BY league_code, league_name
         ORDER BY league_name'
    )->fetchAll();

    $fixtures = History::upcomingFixtures(
        $selectedLeague !== '' ? $selectedLeague : null,
        $teamFilter !== '' ? $teamFilter : null,
        2000
    );
} catch (Throwable $e) {
    $error = $e->getMessage();
}

$totalFixturesAll = 0;
foreach ($leagues as $l) {
    $totalFixturesAll += (int) $l['fixture_count'];
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Upcoming Match Fixtures — Soccer Predictor</title>
  <link rel="stylesheet" href="assets/tailwind.css" />
  <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>⚽</text></svg>" />
</head>
<body class="bg-slate-50 text-slate-800 min-h-screen flex flex-col font-sans">

  <?php require __DIR__ . '/nav.php'; ?>

  <main class="max-w-5xl mx-auto px-4 py-8 flex-1 w-full space-y-6">

    <!-- PAGE HEADER -->
    <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-3">
      <div>
        <div class="flex items-center gap-2 text-xs text-slate-500 mb-1">
          <a href="<?= htmlspecialchars($homeUrl) ?>" class="hover:underline">Home</a>
          <span>/</span>
          <span class="text-slate-800 font-medium">Upcoming Fixtures</span>
        </div>
        <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900">📅 Upcoming Match Fixtures</h1>
        <p class="text-sm text-slate-500">All scheduled 2026-27 fixtures across 5 European leagues. Click <strong>Predict</strong> on any fixture for an instant pop-up forecast.</p>
      </div>
      <div class="inline-flex items-center gap-2 bg-green-50 border border-green-200 text-pitch text-xs font-bold px-3.5 py-2 rounded-xl self-start sm:self-auto">
        <span>📋</span>
        <span><?= number_format($totalFixturesAll) ?> Upcoming Fixtures Indexed</span>
      </div>
    </div>

    <!-- FILTER CONTROLS -->
    <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-5 space-y-4">
      <div class="flex flex-wrap items-center gap-2">
        <a href="fixtures.php<?= $teamFilter !== '' ? '?team=' . urlencode($teamFilter) : '' ?>"
           class="text-xs rounded-full px-4 py-2 border transition font-medium <?= $selectedLeague === '' ? 'bg-pitch text-white border-pitch' : 'bg-slate-50 text-slate-700 border-slate-300 hover:border-pitch' ?>">
          All Leagues (<?= number_format($totalFixturesAll) ?>)
        </a>
        <?php foreach ($leagues as $l): ?>
          <a href="fixtures.php?league=<?= urlencode($l['league_code']) ?><?= $teamFilter !== '' ? '&team=' . urlencode($teamFilter) : '' ?>"
             class="text-xs rounded-full px-4 py-2 border transition font-medium <?= $selectedLeague === $l['league_code'] ? 'bg-pitch text-white border-pitch' : 'bg-slate-50 text-slate-700 border-slate-300 hover:border-pitch' ?>">
            <?= htmlspecialchars($l['league_name']) ?> (<?= (int) $l['fixture_count'] ?>)
          </a>
        <?php endforeach; ?>
      </div>

      <div class="flex flex-col sm:flex-row gap-3 items-stretch sm:items-center justify-between pt-2 border-t border-slate-100">
        <div class="flex-1">
          <input type="text" id="fixtureSearch" value="<?= htmlspecialchars($teamFilter) ?>"
            placeholder="Instant filter by club, date, or matchday (e.g. Arsenal, Barcelona, 2026-12)..."
            class="w-full text-sm rounded-lg border border-slate-300 px-3.5 py-2.5 focus:outline-none focus:ring-2 focus:ring-pitch focus:border-pitch" />
        </div>
        <div class="flex items-center gap-2 text-xs">
          <button type="button" data-range="all" class="range-btn px-3 py-2 rounded-lg font-semibold border bg-pitch text-white border-pitch transition">All (<?= count($fixtures) ?>)</button>
          <button type="button" data-range="7d" class="range-btn px-3 py-2 rounded-lg font-semibold border bg-slate-50 text-slate-700 border-slate-300 hover:border-pitch transition">Next 7 Days</button>
          <button type="button" data-range="30d" class="range-btn px-3 py-2 rounded-lg font-semibold border bg-slate-50 text-slate-700 border-slate-300 hover:border-pitch transition">Next 30 Days</button>
        </div>
      </div>
    </div>

    <?php if ($error !== null): ?>
      <div class="bg-red-50 border border-red-200 text-red-700 rounded-2xl p-5 text-sm">
        <strong>Error:</strong> <?= htmlspecialchars($error) ?>
      </div>
    <?php endif; ?>

    <!-- FIXTURES TABLE -->
    <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-5 sm:p-6">
      <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
        <h2 class="font-bold text-slate-800 text-sm">
          Showing <span id="visibleFixtureCount"><?= number_format(count($fixtures)) ?></span> upcoming matches
        </h2>
        <span class="text-xs text-slate-400">Powered by latest match results through <?= htmlspecialchars($latestMatchDate) ?></span>
      </div>

      <?php if (!$fixtures): ?>
        <div class="text-center py-10 text-slate-500 text-sm">No upcoming fixtures matched your filter.</div>
      <?php else: ?>
        <div class="overflow-x-auto">
          <table class="w-full text-sm" id="fixturesTable">
            <thead>
              <tr class="text-left text-xs text-slate-400 border-b border-slate-200">
                <th class="py-2 pr-3 font-medium">Date &amp; Time</th>
                <th class="py-2 pr-3 font-medium">Competition</th>
                <th class="py-2 pr-3 font-medium">Matchup</th>
                <th class="py-2 text-right font-medium">Action</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($fixtures as $f): ?>
                <?php
                  $searchBlob = mb_strtolower(
                      $f['home_team'] . ' ' . $f['away_team'] . ' ' . $f['league_name'] . ' ' . $f['round_name'] . ' ' . $f['match_date']
                  );
                ?>
                <tr class="fixture-row border-b border-slate-100 last:border-0 hover:bg-slate-50/70 transition"
                    data-date="<?= htmlspecialchars($f['match_date']) ?>"
                    data-search="<?= htmlspecialchars($searchBlob) ?>">
                  <td class="py-3 pr-3 whitespace-nowrap">
                    <div class="font-semibold text-slate-800 text-xs sm:text-sm"><?= htmlspecialchars($f['match_date']) ?></div>
                    <?php if (!empty($f['match_time'])): ?>
                      <div class="text-[11px] text-slate-400 font-mono"><?= htmlspecialchars($f['match_time']) ?></div>
                    <?php endif; ?>
                  </td>
                  <td class="py-3 pr-3">
                    <div class="text-xs font-semibold text-slate-700"><?= htmlspecialchars($f['league_name']) ?></div>
                    <?php if (!empty($f['round_name'])): ?>
                      <div class="text-[11px] text-slate-400"><?= htmlspecialchars($f['round_name']) ?></div>
                    <?php endif; ?>
                  </td>
                  <td class="py-3 pr-3">
                    <div class="flex flex-wrap items-center gap-1.5">
                      <a href="history.php?team=<?= urlencode($f['home_team']) ?>" class="font-bold text-slate-900 hover:text-pitch hover:underline"><?= htmlspecialchars($f['home_team']) ?></a>
                      <span class="text-xs text-slate-400">vs</span>
                      <a href="history.php?team=<?= urlencode($f['away_team']) ?>" class="font-bold text-slate-900 hover:text-pitch hover:underline"><?= htmlspecialchars($f['away_team']) ?></a>
                    </div>
                  </td>
                  <td class="py-3 text-right whitespace-nowrap">
                    <button type="button"
                      class="predict-popup-btn inline-flex items-center gap-1.5 bg-pitch hover:bg-pitch-dark text-white text-xs font-semibold px-3.5 py-2 rounded-lg shadow-sm transition"
                      data-home="<?= htmlspecialchars($f['home_team']) ?>"
                      data-away="<?= htmlspecialchars($f['away_team']) ?>"
                      data-date="<?= htmlspecialchars($f['match_date']) ?>"
                      data-time="<?= htmlspecialchars((string) ($f['match_time'] ?? '')) ?>"
                      data-league="<?= htmlspecialchars($f['league_name']) ?>"
                      data-round="<?= htmlspecialchars((string) ($f['round_name'] ?? '')) ?>">
                      <span>🔮</span>
                      <span>Predict</span>
                    </button>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>

  </main>

  <?php require __DIR__ . '/footer.php'; ?>

  <script src="assets/prediction-modal.js"></script>
  <script>
    const searchInput = document.getElementById('fixtureSearch');
    const rows = Array.from(document.querySelectorAll('.fixture-row'));
    const countEl = document.getElementById('visibleFixtureCount');
    const rangeBtns = Array.from(document.querySelectorAll('.range-btn'));
    let activeRange = 'all';

    function formatIso(d) {
      return d.toISOString().slice(0, 10);
    }

    function applyFilters() {
      const q = (searchInput?.value || '').trim().toLowerCase();
      const now = new Date();
      const todayIso = formatIso(now);
      let maxIso = null;
      if (activeRange === '7d') {
        const d = new Date(now.getTime() + 7 * 86400000);
        maxIso = formatIso(d);
      } else if (activeRange === '30d') {
        const d = new Date(now.getTime() + 30 * 86400000);
        maxIso = formatIso(d);
      }

      let visible = 0;
      for (const row of rows) {
        const rDate = row.dataset.date || '';
        const rSearch = row.dataset.search || '';
        const matchesQuery = !q || rSearch.includes(q);
        const matchesRange = activeRange === 'all' || (rDate >= todayIso && rDate <= maxIso);
        const show = matchesQuery && matchesRange;
        row.classList.toggle('hidden', !show);
        if (show) visible++;
      }
      if (countEl) countEl.textContent = visible.toLocaleString();
    }

    if (searchInput) {
      searchInput.addEventListener('input', applyFilters);
    }

    rangeBtns.forEach((btn) => {
      btn.addEventListener('click', () => {
        activeRange = btn.dataset.range || 'all';
        rangeBtns.forEach((b) => {
          const on = b === btn;
          b.className = 'range-btn px-3 py-2 rounded-lg font-semibold border transition ' + (
            on ? 'bg-pitch text-white border-pitch' : 'bg-slate-50 text-slate-700 border-slate-300 hover:border-pitch'
          );
        });
        applyFilters();
      });
    });

    document.addEventListener('click', (e) => {
      const btn = e.target.closest('.predict-popup-btn');
      if (!btn) return;
      openPredictionModal(btn.dataset.home, btn.dataset.away, {
        date: btn.dataset.date,
        time: btn.dataset.time,
        league: btn.dataset.league,
        round: btn.dataset.round,
      });
    });
  </script>
</body>
</html>
