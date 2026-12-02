<?php
/**
 * Soccer Predictor — Dedicated Head-to-Head Comparison Page
 */
declare(strict_types=1);

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/Ratings.php';
require_once __DIR__ . '/../src/PoissonModel.php';
require_once __DIR__ . '/../src/Predictor.php';
require_once __DIR__ . '/../src/History.php';

$activePage = 'h2h';
$teamAInput = trim($_GET['team_a'] ?? 'FC Barcelona');
$teamBInput = trim($_GET['team_b'] ?? 'Real Madrid CF');
$lastN = max(1, min(30, (int) ($_GET['last'] ?? 10)));
$h2h = null;
$error = null;

if ($teamAInput !== '' && $teamBInput !== '') {
    try {
        $h2h = History::headToHead($teamAInput, $teamBInput, $lastN);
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
  <title><?= htmlspecialchars($h2h ? $h2h['team_a'] . ' vs ' . $h2h['team_b'] : 'Head-to-Head') ?> — Soccer Predictor</title>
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
        <span class="text-slate-800 font-medium">Head-to-Head</span>
      </div>
      <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900">🤝 Head-to-Head Rivalry History</h1>
      <p class="text-sm text-slate-500">Examine all historical meetings, scorelines, and win dominance between any two clubs.</p>
    </div>

    <!-- COMPARISON FORM -->
    <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-6">
      <form action="h2h.php" method="GET" class="grid sm:grid-cols-[1fr_auto_1fr_auto_auto] gap-3 items-end">
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Club A</label>
          <input list="teamList" name="team_a" required placeholder="e.g. Barcelona, Arsenal" value="<?= htmlspecialchars($teamAInput) ?>"
            class="w-full rounded-lg border border-slate-300 px-3 py-2.5 focus:outline-none focus:ring-2 focus:ring-pitch focus:border-pitch text-sm" />
        </div>

        <div class="hidden sm:flex items-center justify-center text-slate-400 pb-2.5 font-bold uppercase text-xs">vs</div>

        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Club B</label>
          <input list="teamList" name="team_b" required placeholder="e.g. Real Madrid, Chelsea" value="<?= htmlspecialchars($teamBInput) ?>"
            class="w-full rounded-lg border border-slate-300 px-3 py-2.5 focus:outline-none focus:ring-2 focus:ring-pitch focus:border-pitch text-sm" />
        </div>

        <div class="w-24">
          <label class="block text-xs font-semibold text-slate-600 mb-1">Last</label>
          <input type="number" name="last" value="<?= $lastN ?>" min="1" max="30"
            class="w-full rounded-lg border border-slate-300 px-3 py-2.5 focus:outline-none focus:ring-2 focus:ring-pitch focus:border-pitch text-sm" />
        </div>

        <button type="submit" class="bg-pitch hover:bg-pitch-dark text-white font-semibold rounded-lg px-6 py-2.5 shadow transition text-sm">
          Compare
        </button>
      </form>
      <datalist id="teamList"></datalist>

      <!-- Derby Shortcuts -->
      <div class="mt-4 pt-3 border-t border-slate-100 flex flex-wrap items-center gap-2 text-xs">
        <span class="text-slate-400 font-medium">Famous Derbies:</span>
        <a href="h2h.php?team_a=FC+Barcelona&team_b=Real+Madrid+CF" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-2.5 py-1 rounded-md transition">El Clásico</a>
        <a href="h2h.php?team_a=Arsenal+FC&team_b=Chelsea+FC" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-2.5 py-1 rounded-md transition">Arsenal vs Chelsea</a>
        <a href="h2h.php?team_a=FC+Internazionale+Milano&team_b=AC+Milan" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-2.5 py-1 rounded-md transition">Derby della Madonnina</a>
        <a href="h2h.php?team_a=Borussia+Dortmund&team_b=FC+Bayern+M%C3%BCnchen" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-2.5 py-1 rounded-md transition">Der Klassiker</a>
      </div>
    </div>

    <!-- ERROR STATE -->
    <?php if ($error !== null): ?>
      <div class="bg-red-50 border border-red-200 text-red-700 rounded-2xl p-5 text-sm">
        <strong>Error:</strong> <?= htmlspecialchars($error) ?>
      </div>
    <?php endif; ?>

    <!-- RESULTS -->
    <?php if ($h2h !== null): ?>
      <?php
        $w = $h2h['wins'];
        $total = $h2h['total_meetings'] ?: 1;
        $aPct = round(($w[$h2h['team_a']] / $total) * 100, 1);
        $dPct = round(($w['draws'] / $total) * 100, 1);
        $bPct = round(($w[$h2h['team_b']] / $total) * 100, 1);
      ?>
      <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-6 space-y-6">

        <div class="flex flex-col sm:flex-row sm:items-center justify-between pb-4 border-b border-slate-100 gap-2">
          <div>
            <h2 class="text-xl sm:text-2xl font-extrabold text-slate-900">
              <?= htmlspecialchars($h2h['team_a']) ?>
              <span class="text-slate-400 font-normal text-lg">vs</span>
              <?= htmlspecialchars($h2h['team_b']) ?>
            </h2>
            <p class="text-xs text-slate-500">Historical encounter record in the database</p>
          </div>
          <div class="flex items-center gap-2">
            <span class="text-xs bg-slate-100 text-slate-600 rounded-full px-3 py-1 font-semibold">
              <?= $h2h['total_meetings'] ?> meetings total
            </span>
            <a href="predict.php?home=<?= urlencode($h2h['team_a']) ?>&away=<?= urlencode($h2h['team_b']) ?>"
               class="text-xs text-pitch hover:underline font-semibold bg-green-50 border border-green-200 px-3 py-1 rounded-full">
              Predict Next Clash &rarr;
            </a>
          </div>
        </div>

        <!-- WIN DISTRIBUTION -->
        <div>
          <div class="flex justify-between text-sm mb-2 font-medium">
            <span class="text-pitch font-bold"><?= htmlspecialchars($h2h['team_a']) ?>: <?= $w[$h2h['team_a']] ?> wins (<?= $aPct ?>%)</span>
            <span class="text-amber-500 font-bold">Draws: <?= $w['draws'] ?> (<?= $dPct ?>%)</span>
            <span class="text-sky-600 font-bold"><?= htmlspecialchars($h2h['team_b']) ?>: <?= $w[$h2h['team_b']] ?> wins (<?= $bPct ?>%)</span>
          </div>
          <div class="w-full h-4 rounded-full overflow-hidden flex shadow-inner bg-slate-100">
            <div class="bg-pitch h-full transition-all" style="width: <?= $aPct ?>%" title="<?= htmlspecialchars($h2h['team_a']) ?> wins"></div>
            <div class="bg-amber-400 h-full transition-all" style="width: <?= $dPct ?>%" title="Draws"></div>
            <div class="bg-sky-500 h-full transition-all" style="width: <?= $bPct ?>%" title="<?= htmlspecialchars($h2h['team_b']) ?> wins"></div>
          </div>
        </div>

        <!-- RECENT MEETINGS -->
        <div>
          <h3 class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-3">
            Last <?= count($h2h['recent_meetings']) ?> Matches
          </h3>
          <div class="overflow-x-auto">
            <table class="w-full text-sm">
              <thead>
                <tr class="text-left text-xs text-slate-400 border-b border-slate-200">
                  <th class="py-2 pr-3 font-medium">Date</th>
                  <th class="py-2 pr-3 font-medium">Meeting</th>
                  <th class="py-2 pr-3 font-medium">Winner</th>
                  <th class="py-2 font-medium">Competition</th>
                </tr>
              </thead>
              <tbody>
                <?php if (empty($h2h['recent_meetings'])): ?>
                  <tr><td colspan="4" class="py-4 text-center text-slate-400">No previous matches recorded between these two clubs.</td></tr>
                <?php else: ?>
                  <?php foreach ($h2h['recent_meetings'] as $m): ?>
                    <tr class="border-b border-slate-100 last:border-0 hover:bg-slate-50/50">
                      <td class="py-2.5 pr-3 text-slate-500 whitespace-nowrap text-xs"><?= htmlspecialchars($m['date']) ?></td>
                      <td class="py-2.5 pr-3">
                        <strong class="text-slate-800"><?= htmlspecialchars($m['home']) ?></strong>
                        <span class="font-mono bg-slate-100 px-2 py-0.5 rounded font-bold mx-1"><?= htmlspecialchars($m['score']) ?></span>
                        <span class="text-slate-600"><?= htmlspecialchars($m['away']) ?></span>
                      </td>
                      <td class="py-2.5 pr-3">
                        <?php if ($m['winner']): ?>
                          <span class="text-xs font-semibold px-2 py-0.5 rounded <?= $m['winner'] === $h2h['team_a'] ? 'bg-green-100 text-green-800' : 'bg-sky-100 text-sky-800' ?>">
                            <?= htmlspecialchars($m['winner']) ?>
                          </span>
                        <?php else: ?>
                          <span class="text-xs font-semibold px-2 py-0.5 rounded bg-amber-100 text-amber-800">Draw</span>
                        <?php endif; ?>
                      </td>
                      <td class="py-2.5 text-slate-500 text-xs whitespace-nowrap"><?= htmlspecialchars($m['league']) ?> (<?= htmlspecialchars($m['season']) ?>)</td>
                    </tr>
                  <?php endforeach; ?>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>

      </div>
    <?php endif; ?>

  </main>

  <?php require __DIR__ . '/footer.php'; ?>

  <script>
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
