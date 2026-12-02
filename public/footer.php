<?php
/**
 * Shared Footer for Soccer Predictor Subpages
 */
$isInsidePublicUrl = str_contains($_SERVER['REQUEST_URI'] ?? '', '/public/');
$homeUrl = $isInsidePublicUrl ? '../index.php' : 'index.php';
?>
<footer class="bg-white border-t border-slate-200 mt-12 py-8 text-xs text-slate-500">
  <div class="max-w-6xl mx-auto px-4 flex flex-col md:flex-row items-center justify-between gap-4">
    <div class="flex items-center gap-2">
      <span class="text-xl">⚽</span>
      <span class="font-semibold text-slate-700">Soccer Predictor</span>
      <span>— PHP 8.2+ / MySQL / Tailwind CSS / Vanilla JS</span>
    </div>

    <div class="flex flex-wrap gap-4 text-xs">
      <a href="<?= htmlspecialchars($homeUrl) ?>" class="hover:text-pitch">Home</a>
      <a href="fixtures.php" class="hover:text-pitch">Upcoming Fixtures</a>
      <a href="predict.php" class="hover:text-pitch">Predict</a>
      <a href="history.php" class="hover:text-pitch">Team History</a>
      <a href="h2h.php" class="hover:text-pitch">Head-to-Head</a>
      <a href="teams.php" class="hover:text-pitch">Teams Directory</a>
      <a href="accuracy.php" class="hover:text-pitch">Accuracy Report</a>
      <a href="status.php" class="hover:text-pitch">System Status</a>
      <a href="index.html" class="hover:text-pitch font-semibold">Single-Page App</a>
    </div>

    <div>
      Historical Data: openfootball/football.json (public dataset)
    </div>
  </div>
</footer>
