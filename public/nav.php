<?php
/**
 * Shared Navigation Header for Soccer Predictor Subpages
 */
$activePage = $activePage ?? '';
$isInsidePublicUrl = str_contains($_SERVER['REQUEST_URI'] ?? '', '/public/');
$homeUrl = $isInsidePublicUrl ? '../index.php' : 'index.php';
?>
<header class="bg-white border-b border-slate-200 sticky top-0 z-40 shadow-sm">
  <div class="max-w-6xl mx-auto px-4 py-3 flex items-center justify-between">
    <a href="<?= htmlspecialchars($homeUrl) ?>" class="flex items-center gap-3 group">
      <span class="text-3xl transition-transform group-hover:scale-110">⚽</span>
      <div>
        <span class="text-lg font-bold text-slate-900 flex items-center gap-2">
          Soccer Predictor
          <span class="text-[10px] uppercase font-semibold bg-green-100 text-green-800 px-2 py-0.5 rounded-full border border-green-200">v2.0</span>
        </span>
        <p class="text-xs text-slate-500">Dual-Engine Football Analytics & Prediction</p>
      </div>
    </a>

    <!-- Navigation Links -->
    <nav class="hidden md:flex items-center gap-1 text-sm font-medium">
      <a href="<?= htmlspecialchars($homeUrl) ?>" class="px-3 py-1.5 rounded-lg <?= $activePage === 'home' ? 'bg-slate-100 text-slate-900 font-semibold' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900 transition' ?>">Home</a>
      <a href="fixtures.php" class="px-3 py-1.5 rounded-lg <?= $activePage === 'fixtures' ? 'bg-pitch text-white font-semibold' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900 transition' ?>">Fixtures</a>
      <a href="predict.php" class="px-3 py-1.5 rounded-lg <?= $activePage === 'predict' ? 'bg-pitch text-white font-semibold' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900 transition' ?>">Predict</a>
      <a href="history.php" class="px-3 py-1.5 rounded-lg <?= $activePage === 'history' ? 'bg-pitch text-white font-semibold' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900 transition' ?>">Team History</a>
      <a href="h2h.php" class="px-3 py-1.5 rounded-lg <?= $activePage === 'h2h' ? 'bg-pitch text-white font-semibold' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900 transition' ?>">Head-to-Head</a>
      <a href="teams.php" class="px-3 py-1.5 rounded-lg <?= $activePage === 'teams' ? 'bg-pitch text-white font-semibold' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900 transition' ?>">Browse Teams</a>
      <a href="accuracy.php" class="px-3 py-1.5 rounded-lg <?= $activePage === 'accuracy' ? 'bg-pitch text-white font-semibold' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900 transition' ?>">Accuracy</a>
      <a href="status.php" class="px-3 py-1.5 rounded-lg <?= $activePage === 'status' ? 'bg-pitch text-white font-semibold' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900 transition' ?>">Status</a>
    </nav>

    <!-- App CTA -->
    <div class="flex items-center gap-2">
      <a href="index.html" class="bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold px-3 py-2 rounded-lg border border-slate-300 transition">
        Full SPA Mode
      </a>
    </div>
  </div>

  <!-- Mobile Sub-Navigation -->
  <div class="md:hidden flex overflow-x-auto gap-1 px-4 py-2 bg-slate-50 border-t border-slate-200 text-xs font-medium">
    <a href="<?= htmlspecialchars($homeUrl) ?>" class="whitespace-nowrap px-2.5 py-1 rounded <?= $activePage === 'home' ? 'bg-slate-200 text-slate-900 font-bold' : 'text-slate-600' ?>">Home</a>
    <a href="fixtures.php" class="whitespace-nowrap px-2.5 py-1 rounded <?= $activePage === 'fixtures' ? 'bg-pitch text-white' : 'text-slate-600' ?>">Fixtures</a>
    <a href="predict.php" class="whitespace-nowrap px-2.5 py-1 rounded <?= $activePage === 'predict' ? 'bg-pitch text-white' : 'text-slate-600' ?>">Predict</a>
    <a href="history.php" class="whitespace-nowrap px-2.5 py-1 rounded <?= $activePage === 'history' ? 'bg-pitch text-white' : 'text-slate-600' ?>">History</a>
    <a href="h2h.php" class="whitespace-nowrap px-2.5 py-1 rounded <?= $activePage === 'h2h' ? 'bg-pitch text-white' : 'text-slate-600' ?>">H2H</a>
    <a href="teams.php" class="whitespace-nowrap px-2.5 py-1 rounded <?= $activePage === 'teams' ? 'bg-pitch text-white' : 'text-slate-600' ?>">Teams</a>
    <a href="accuracy.php" class="whitespace-nowrap px-2.5 py-1 rounded <?= $activePage === 'accuracy' ? 'bg-pitch text-white' : 'text-slate-600' ?>">Accuracy</a>
    <a href="status.php" class="whitespace-nowrap px-2.5 py-1 rounded <?= $activePage === 'status' ? 'bg-pitch text-white' : 'text-slate-600' ?>">Status</a>
  </div>
</header>
