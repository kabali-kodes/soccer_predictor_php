<?php
/**
 * Soccer Predictor — Browse Teams & Leagues Directory
 */
declare(strict_types=1);

require_once __DIR__ . '/../src/Database.php';

$activePage = 'teams';
$selectedLeague = trim($_GET['league'] ?? '');

$pdo = Database::connection();

// Get list of leagues with match counts
$leagues = $pdo->query(
    'SELECT league_code, league_name, COUNT(*) as match_count
     FROM matches
     GROUP BY league_code, league_name
     ORDER BY league_name'
)->fetchAll();

// Get teams
if ($selectedLeague !== '') {
    $stmt = $pdo->prepare(
        'SELECT DISTINCT t.name, t.id
         FROM teams t
         JOIN matches m ON m.home_team_id = t.id OR m.away_team_id = t.id
         WHERE m.league_code = :league
         ORDER BY t.name'
    );
    $stmt->execute(['league' => $selectedLeague]);
    $teams = $stmt->fetchAll();
} else {
    $teams = $pdo->query('SELECT id, name FROM teams ORDER BY name')->fetchAll();
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Browse Teams & Leagues — Soccer Predictor</title>
  <link rel="stylesheet" href="assets/tailwind.css" />
  <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>⚽</text></svg>" />
</head>
<body class="bg-slate-50 text-slate-800 min-h-screen flex flex-col font-sans">

  <?php require __DIR__ . '/nav.php'; ?>

  <main class="max-w-5xl mx-auto px-4 py-8 flex-1 w-full space-y-6">

    <!-- PAGE HEADER -->
    <div>
      <div class="flex items-center gap-2 text-xs text-slate-500 mb-1">
        <a href="<?= htmlspecialchars($homeUrl) ?>" class="hover:underline">Home</a>
        <span>/</span>
        <span class="text-slate-800 font-medium">Browse Teams</span>
      </div>
      <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900">📋 Clubs & Leagues Directory</h1>
      <p class="text-sm text-slate-500">Every football club indexed across 5 top European divisions. Click any club to inspect its history.</p>
    </div>

    <!-- LEAGUE FILTER CHIPS -->
    <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-6 space-y-4">
      <div class="flex flex-wrap items-center gap-2">
        <a href="teams.php"
           class="text-xs rounded-full px-4 py-2 border transition font-medium <?= $selectedLeague === '' ? 'bg-pitch text-white border-pitch' : 'bg-slate-50 text-slate-700 border-slate-300 hover:border-pitch' ?>">
          All Leagues (<?= count($pdo->query('SELECT id FROM teams')->fetchAll()) ?> clubs)
        </a>
        <?php foreach ($leagues as $l): ?>
          <a href="teams.php?league=<?= urlencode($l['league_code']) ?>"
             class="text-xs rounded-full px-4 py-2 border transition font-medium <?= $selectedLeague === $l['league_code'] ? 'bg-pitch text-white border-pitch' : 'bg-slate-50 text-slate-700 border-slate-300 hover:border-pitch' ?>">
            <?= htmlspecialchars($l['league_name']) ?>
          </a>
        <?php endforeach; ?>
      </div>

      <!-- SEARCH BOX -->
      <div class="pt-2">
        <input type="text" id="clubFilter" placeholder="Filter clubs by name (e.g. Manchester, Madrid, Bayern)..."
          class="w-full text-sm rounded-lg border border-slate-300 px-3.5 py-2.5 focus:outline-none focus:ring-2 focus:ring-pitch focus:border-pitch" />
      </div>
    </div>

    <!-- TEAMS GRID -->
    <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-6">
      <div class="flex items-center justify-between mb-4">
        <h2 class="font-bold text-slate-800 text-sm">
          Showing <span id="clubCount"><?= count($teams) ?></span> clubs
          <?= $selectedLeague ? 'in selected league' : 'across all competitions' ?>
        </h2>
        <span class="text-xs text-slate-400">Click any club for full records & recent form</span>
      </div>

      <div id="clubsList" class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-2.5">
        <?php foreach ($teams as $t): ?>
          <a href="history.php?team=<?= urlencode($t['name']) ?>"
             data-name="<?= htmlspecialchars(mb_strtolower($t['name'])) ?>"
             class="club-item text-left text-xs sm:text-sm bg-slate-50 hover:bg-green-50/70 hover:border-pitch/50 border border-slate-200 rounded-xl px-3 py-2.5 truncate transition flex items-center justify-between group"
             title="<?= htmlspecialchars($t['name']) ?>">
            <span class="truncate font-medium text-slate-800 group-hover:text-pitch"><?= htmlspecialchars($t['name']) ?></span>
            <span class="text-slate-300 group-hover:text-pitch text-xs ml-1">&rarr;</span>
          </a>
        <?php endforeach; ?>
      </div>
    </div>

  </main>

  <?php require __DIR__ . '/footer.php'; ?>

  <script>
    const filterInput = document.getElementById('clubFilter');
    const clubs = document.querySelectorAll('.club-item');
    const countEl = document.getElementById('clubCount');

    filterInput.addEventListener('input', () => {
      const q = filterInput.value.toLowerCase().trim();
      let visible = 0;
      clubs.forEach(c => {
        const matches = !q || c.dataset.name.includes(q);
        c.classList.toggle('hidden', !matches);
        if (matches) visible++;
      });
      countEl.textContent = visible;
    });
  </script>
</body>
</html>
