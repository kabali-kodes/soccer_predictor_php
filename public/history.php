<?php
/**
 * Soccer Predictor — Dedicated Team History Page
 */
declare(strict_types=1);

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/Ratings.php';
require_once __DIR__ . '/../src/PoissonModel.php';
require_once __DIR__ . '/../src/Predictor.php';
require_once __DIR__ . '/../src/History.php';

$activePage = 'history';
$teamInput = trim($_GET['team'] ?? 'Liverpool');
$lastN = max(1, min(100, (int) ($_GET['last'] ?? 10)));
$history = null;
$upcomingFixtures = [];
$error = null;

if ($teamInput !== '') {
    try {
        $history = History::teamHistory($teamInput, $lastN);
        $upcomingFixtures = History::upcomingFixtures(null, $history['team'], 10);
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
  <title><?= htmlspecialchars($history ? $history['team'] . ' - History' : 'Team History') ?> — Soccer Predictor</title>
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
        <span class="text-slate-800 font-medium">Team History</span>
      </div>
      <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900">📜 Club Historical Record & Form</h1>
      <p class="text-sm text-slate-500">Query all-time wins, draws, losses, goal differences, and chronological form for any indexed club.</p>
    </div>

    <!-- SEARCH FORM -->
    <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-6">
      <form action="history.php" method="GET" class="flex flex-wrap gap-3 items-end">
        <div class="flex-1 min-w-[200px]">
          <label class="block text-xs font-semibold text-slate-600 mb-1">Select / Type Club Name</label>
          <input list="teamList" name="team" required placeholder="e.g. Liverpool, Real Madrid, Inter" value="<?= htmlspecialchars($teamInput) ?>"
            class="w-full rounded-lg border border-slate-300 px-3 py-2.5 focus:outline-none focus:ring-2 focus:ring-pitch focus:border-pitch text-sm" />
        </div>
        <div class="w-32">
          <label class="block text-xs font-semibold text-slate-600 mb-1">Last Matches</label>
          <input type="number" name="last" value="<?= $lastN ?>" min="1" max="100"
            class="w-full rounded-lg border border-slate-300 px-3 py-2.5 focus:outline-none focus:ring-2 focus:ring-pitch focus:border-pitch text-sm" />
        </div>
        <button type="submit" class="bg-pitch hover:bg-pitch-dark text-white font-semibold rounded-lg px-6 py-2.5 shadow transition text-sm">
          Show History
        </button>
      </form>
      <datalist id="teamList"></datalist>

      <!-- Quick Team Shortcuts -->
      <div class="mt-4 pt-3 border-t border-slate-100 flex flex-wrap items-center gap-2 text-xs">
        <span class="text-slate-400 font-medium">Popular Clubs:</span>
        <a href="history.php?team=Liverpool+FC" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-2.5 py-1 rounded-md transition">Liverpool</a>
        <a href="history.php?team=Arsenal+FC" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-2.5 py-1 rounded-md transition">Arsenal</a>
        <a href="history.php?team=FC+Barcelona" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-2.5 py-1 rounded-md transition">Barcelona</a>
        <a href="history.php?team=Real+Madrid+CF" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-2.5 py-1 rounded-md transition">Real Madrid</a>
        <a href="history.php?team=FC+Bayern+M%C3%BCnchen" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-2.5 py-1 rounded-md transition">Bayern</a>
        <a href="history.php?team=Paris+Saint-Germain+FC" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-2.5 py-1 rounded-md transition">PSG</a>
      </div>
    </div>

    <!-- ERROR STATE -->
    <?php if ($error !== null): ?>
      <div class="bg-red-50 border border-red-200 text-red-700 rounded-2xl p-5 text-sm">
        <strong>Error:</strong> <?= htmlspecialchars($error) ?>
      </div>
    <?php endif; ?>

    <!-- HISTORY RESULTS -->
    <?php if ($history !== null): ?>
      <?php
        $h = $history;
        $r = $h['record'];
        $g = $h['goals'];
        $winRate = $h['total_matches'] > 0 ? round(($r['wins'] / $h['total_matches']) * 100, 1) : 0;
      ?>
      <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-6 space-y-6">

        <div class="flex flex-col sm:flex-row sm:items-center justify-between pb-4 border-b border-slate-100 gap-2">
          <div>
            <h2 class="text-xl sm:text-2xl font-extrabold text-slate-900"><?= htmlspecialchars($h['team']) ?></h2>
            <p class="text-xs text-slate-500">
              Record compiled across all seasons in the database
              <?php if (!empty($h['recent_form'][0]['date'])): ?>
                • Latest match: <strong class="text-slate-700"><?= htmlspecialchars($h['recent_form'][0]['date']) ?></strong>
              <?php endif; ?>
            </p>
          </div>
          <div class="flex items-center gap-2">
            <span class="text-xs bg-slate-100 text-slate-600 rounded-full px-3 py-1 font-semibold">
              <?= $h['total_matches'] ?> matches on record
            </span>
            <a href="predict.php?home=<?= urlencode($h['team']) ?>"
               class="text-xs text-pitch hover:underline font-semibold bg-green-50 border border-green-200 px-3 py-1 rounded-full">
              Predict Next Match &rarr;
            </a>
          </div>
        </div>

        <!-- STATS CARDS -->
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
          <div class="bg-slate-50 rounded-xl p-4 text-center border border-slate-100">
            <div class="text-3xl font-extrabold text-pitch"><?= $r['wins'] ?></div>
            <div class="text-xs text-slate-500 font-semibold uppercase mt-0.5">Wins (<?= $winRate ?>%)</div>
          </div>
          <div class="bg-slate-50 rounded-xl p-4 text-center border border-slate-100">
            <div class="text-3xl font-extrabold text-amber-500"><?= $r['draws'] ?></div>
            <div class="text-xs text-slate-500 font-semibold uppercase mt-0.5">Draws</div>
          </div>
          <div class="bg-slate-50 rounded-xl p-4 text-center border border-slate-100">
            <div class="text-3xl font-extrabold text-red-500"><?= $r['losses'] ?></div>
            <div class="text-xs text-slate-500 font-semibold uppercase mt-0.5">Losses</div>
          </div>
          <div class="bg-slate-50 rounded-xl p-4 text-center border border-slate-100">
            <div class="text-3xl font-extrabold <?= $g['difference'] >= 0 ? 'text-pitch' : 'text-red-500' ?>">
              <?= $g['difference'] >= 0 ? '+' : '' ?><?= $g['difference'] ?>
            </div>
            <div class="text-xs text-slate-500 font-semibold uppercase mt-0.5">Goal Diff (<?= $g['for'] ?>:<?= $g['against'] ?>)</div>
          </div>
        </div>

        <!-- FORM OVERVIEW -->
        <div class="flex items-center justify-between bg-slate-50 rounded-xl p-4 border border-slate-100 flex-wrap gap-2 text-sm">
          <div class="text-slate-600">
            Recent Form (Oldest &rarr; Newest):
          </div>
          <div class="flex items-center gap-1.5 font-bold text-xs">
            <?php foreach (str_split($h['recent_form_string']) as $res): ?>
              <?php
                $bg = match($res) {
                    'W' => 'bg-pitch text-white',
                    'D' => 'bg-amber-400 text-white',
                    'L' => 'bg-red-400 text-white',
                    default => 'bg-slate-200 text-slate-600'
                };
              ?>
              <span class="w-6 h-6 rounded flex items-center justify-center <?= $bg ?>"><?= $res ?></span>
            <?php endforeach; ?>
          </div>
        </div>

        <!-- RECENT MATCHES TABLE -->
        <div>
          <h3 class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-3">
            Last <?= count($h['recent_form']) ?> Match Results
          </h3>
          <div class="overflow-x-auto">
            <table class="w-full text-sm">
              <thead>
                <tr class="text-left text-xs text-slate-400 border-b border-slate-200">
                  <th class="py-2 pr-3 font-medium">Date</th>
                  <th class="py-2 pr-3 font-medium">Fixture</th>
                  <th class="py-2 pr-3 font-medium">Score</th>
                  <th class="py-2 pr-3 font-medium">Result</th>
                  <th class="py-2 font-medium">Competition</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($h['recent_form'] as $m): ?>
                  <?php
                    $badgeBg = match($m['result']) {
                        'W' => 'bg-pitch text-white',
                        'D' => 'bg-amber-400 text-white',
                        'L' => 'bg-red-400 text-white',
                        default => 'bg-slate-200'
                    };
                  ?>
                  <tr class="border-b border-slate-100 last:border-0 hover:bg-slate-50/50">
                    <td class="py-2.5 pr-3 text-slate-500 whitespace-nowrap text-xs"><?= htmlspecialchars($m['date']) ?></td>
                    <td class="py-2.5 pr-3">
                      <span class="text-slate-400 text-xs"><?= htmlspecialchars($m['venue']) ?></span>
                      <a href="history.php?team=<?= urlencode($m['opponent']) ?>" class="font-bold text-slate-800 hover:text-pitch hover:underline"><?= htmlspecialchars($m['opponent']) ?></a>
                    </td>
                    <td class="py-2.5 pr-3 font-mono font-semibold"><?= htmlspecialchars($m['score']) ?></td>
                    <td class="py-2.5 pr-3">
                      <span class="inline-flex items-center justify-center w-6 h-6 rounded text-xs font-bold <?= $badgeBg ?>"><?= $m['result'] ?></span>
                    </td>
                    <td class="py-2.5 text-slate-500 text-xs whitespace-nowrap"><?= htmlspecialchars($m['league']) ?> (<?= htmlspecialchars($m['season']) ?>)</td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>

        <!-- UPCOMING FIXTURES FOR THIS CLUB -->
        <?php if (!empty($upcomingFixtures)): ?>
          <div class="pt-4 border-t border-slate-100">
            <div class="flex items-center justify-between mb-3">
              <h3 class="text-xs font-bold uppercase tracking-wider text-slate-400">
                Upcoming Scheduled Fixtures (Next <?= count($upcomingFixtures) ?>)
              </h3>
              <a href="fixtures.php?team=<?= urlencode($h['team']) ?>" class="text-xs font-semibold text-pitch hover:underline">View All Fixtures &rarr;</a>
            </div>
            <div class="overflow-x-auto">
              <table class="w-full text-sm">
                <thead>
                  <tr class="text-left text-xs text-slate-400 border-b border-slate-200">
                    <th class="py-2 pr-3 font-medium">Date</th>
                    <th class="py-2 pr-3 font-medium">Fixture</th>
                    <th class="py-2 pr-3 font-medium">Competition</th>
                    <th class="py-2 text-right font-medium">Prediction</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($upcomingFixtures as $uf): ?>
                    <tr class="border-b border-slate-100 last:border-0 hover:bg-slate-50/50">
                      <td class="py-2.5 pr-3 text-slate-600 whitespace-nowrap text-xs font-medium">
                        <?= htmlspecialchars($uf['match_date']) ?>
                        <?= !empty($uf['match_time']) ? '<span class="text-slate-400 font-mono ml-1">' . htmlspecialchars($uf['match_time']) . '</span>' : '' ?>
                      </td>
                      <td class="py-2.5 pr-3">
                        <strong class="text-slate-900"><?= htmlspecialchars($uf['home_team']) ?></strong>
                        <span class="text-slate-400 text-xs">vs</span>
                        <strong class="text-slate-900"><?= htmlspecialchars($uf['away_team']) ?></strong>
                      </td>
                      <td class="py-2.5 pr-3 text-slate-500 text-xs whitespace-nowrap">
                        <?= htmlspecialchars($uf['league_name']) ?>
                        <?= !empty($uf['round_name']) ? ' (' . htmlspecialchars($uf['round_name']) . ')' : '' ?>
                      </td>
                      <td class="py-2.5 text-right">
                        <button type="button"
                          class="predict-popup-btn inline-flex items-center gap-1 bg-pitch hover:bg-pitch-dark text-white text-xs font-semibold px-3 py-1.5 rounded-lg transition"
                          data-home="<?= htmlspecialchars($uf['home_team']) ?>"
                          data-away="<?= htmlspecialchars($uf['away_team']) ?>"
                          data-date="<?= htmlspecialchars($uf['match_date']) ?>"
                          data-time="<?= htmlspecialchars((string) ($uf['match_time'] ?? '')) ?>"
                          data-league="<?= htmlspecialchars($uf['league_name']) ?>"
                          data-round="<?= htmlspecialchars((string) ($uf['round_name'] ?? '')) ?>">
                          🔮 Predict
                        </button>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>
        <?php endif; ?>

      </div>
    <?php endif; ?>

  </main>

  <?php require __DIR__ . '/footer.php'; ?>

  <script src="assets/prediction-modal.js"></script>
  <script>
    fetch('api.php?action=teams')
      .then(r => r.json())
      .then(json => {
        if (!json.ok) return;
        const dl = document.getElementById('teamList');
        dl.innerHTML = json.data.map(n => `<option value="${n.replace(/"/g, '&quot;')}">`).join('');
      })
      .catch(() => {});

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
