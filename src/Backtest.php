<?php
/**
 * Date-batched, walk-forward evaluation of the live Elo + Poisson model.
 * All matches on a calendar date are forecast from prior-date information;
 * their results are folded into ratings only after that day's forecasts.
 */
require_once __DIR__ . '/PredictionMath.php';
require_once __DIR__ . '/Ratings.php';
require_once __DIR__ . '/PoissonModel.php';
require_once __DIR__ . '/Predictor.php';

final class Backtest
{
    public const DEFAULT_TEST_SEASON = '2026-27';

    public static function run(
        string $testSeason = self::DEFAULT_TEST_SEASON,
        ?float $eloWeight = null,
        ?float $rho = null
    ): array {
        $eloWeight ??= Predictor::ELO_WEIGHT;
        $rho ??= PoissonModel::DIXON_COLES_RHO;
        $pdo = Database::connection();
        $rows = $pdo->query(
            "SELECT m.match_date, m.season, m.league_code, ht.name AS home_name,
                    at.name AS away_name, m.home_goals, m.away_goals
             FROM matches m
             JOIN teams ht ON ht.id = m.home_team_id
             JOIN teams at ON at.id = m.away_team_id
             ORDER BY m.match_date ASC, m.id ASC"
        )->fetchAll();

        $byDate = [];
        foreach ($rows as $row) {
            $byDate[$row['match_date']][] = $row;
        }

        // Elo remains a cross-league team rating; scoring baselines and form
        // are isolated by league so goal rates do not mix different competitions.
        $elo = [];
        $leagueState = [];
        $homeLogs = [];
        $awayLogs = [];
        $allLogs = [];
        $results = [];

        foreach ($byDate as $date => $dayRows) {
            foreach ($dayRows as $r) {
                if ($r['season'] !== $testSeason) {
                    continue;
                }
                $league = $r['league_code'];
                $home = $r['home_name'];
                $away = $r['away_name'];
                $state = $leagueState[$league] ?? null;
                if ($state === null || $state['matches'] === 0
                    || empty($allLogs[$league][$home]) || empty($allLogs[$league][$away])) {
                    continue;
                }

                $avgHome = $state['home_goals'] / $state['matches'];
                $avgAway = $state['away_goals'] / $state['matches'];
                $eloP = Ratings::winDrawLossFromElo(
                    $elo[$home] ?? Ratings::BASE_RATING,
                    $elo[$away] ?? Ratings::BASE_RATING
                );

                [$attHome, $defHome] = PoissonModel::calcWeightedStrengths(
                    $homeLogs[$league][$home] ?? [], $avgHome, $avgAway
                );
                [$attAway, $defAway] = PoissonModel::calcWeightedStrengths(
                    $awayLogs[$league][$away] ?? [], $avgAway, $avgHome
                );
                [$attAllHome, $defAllHome] = PoissonModel::calcOverallNormalizedStrengths(
                    $allLogs[$league][$home], $avgHome, $avgAway
                );
                [$attAllAway, $defAllAway] = PoissonModel::calcOverallNormalizedStrengths(
                    $allLogs[$league][$away], $avgHome, $avgAway
                );

                $blend = PoissonModel::OVERALL_FORM_BLEND;
                $attHome = (1.0 - $blend) * $attHome + $blend * $attAllHome;
                $defHome = (1.0 - $blend) * $defHome + $blend * $defAllHome;
                $attAway = (1.0 - $blend) * $attAway + $blend * $attAllAway;
                $defAway = (1.0 - $blend) * $defAway + $blend * $defAllAway;
                $xgHome = min(max($avgHome * $attHome * $defAway, 0.15), 5.0);
                $xgAway = min(max($avgAway * $attAway * $defHome, 0.15), 5.0);
                $poissonP = PredictionMath::poissonResultProbabilities($xgHome, $xgAway, $rho);
                $probabilities = PredictionMath::blend1x2($eloP, $poissonP, $eloWeight);
                $baseRates = PredictionMath::smoothedResultRates($state['outcomes']);

                $hg = (int) $r['home_goals'];
                $ag = (int) $r['away_goals'];
                $actual = $hg > $ag ? 'home_win' : ($ag > $hg ? 'away_win' : 'draw');
                $ranked = $probabilities;
                arsort($ranked);
                $results[] = [
                    'date' => $date,
                    'league' => $league,
                    'home' => $home,
                    'away' => $away,
                    'score' => "{$hg}-{$ag}",
                    'predicted' => array_key_first($ranked),
                    'actual' => $actual,
                    'probs' => $probabilities,
                    'elo_probs' => $eloP,
                    'poisson_probs' => $poissonP,
                    'baseline_probs' => $baseRates,
                    'expected_goals' => ['home' => $xgHome, 'away' => $xgAway],
                    'dixon_coles_rho' => $rho,
                    'elo_weight' => $eloWeight,
                ];
            }

            // Update only after every forecast for this date is locked.
            foreach ($dayRows as $r) {
                $league = $r['league_code'];
                $home = $r['home_name'];
                $away = $r['away_name'];
                $hg = (int) $r['home_goals'];
                $ag = (int) $r['away_goals'];

                [$elo[$home], $elo[$away]] = PredictionMath::updateElo(
                    $elo[$home] ?? Ratings::BASE_RATING,
                    $elo[$away] ?? Ratings::BASE_RATING,
                    $hg,
                    $ag,
                    Ratings::K_FACTOR,
                    Ratings::HOME_ADVANTAGE
                );

                $leagueState[$league] ??= [
                    'matches' => 0,
                    'home_goals' => 0,
                    'away_goals' => 0,
                    'outcomes' => ['home_win' => 0, 'draw' => 0, 'away_win' => 0],
                ];
                $state =& $leagueState[$league];
                $state['matches']++;
                $state['home_goals'] += $hg;
                $state['away_goals'] += $ag;
                $outcome = $hg > $ag ? 'home_win' : ($ag > $hg ? 'away_win' : 'draw');
                $state['outcomes'][$outcome]++;
                unset($state);

                // Match the live model: index 0 must be the most recent result so
                // exponential decay gives the newest evidence the greatest weight.
                $homeLogs[$league][$home] ??= [];
                $awayLogs[$league][$away] ??= [];
                $allLogs[$league][$home] ??= [];
                $allLogs[$league][$away] ??= [];
                array_unshift($homeLogs[$league][$home], [$hg, $ag]);
                array_unshift($awayLogs[$league][$away], [$ag, $hg]);
                array_unshift($allLogs[$league][$home], [$hg, $ag, true]);
                array_unshift($allLogs[$league][$away], [$ag, $hg, false]);
                if (count($homeLogs[$league][$home]) > PoissonModel::LOOKBACK_MATCHES) {
                    array_pop($homeLogs[$league][$home]);
                }
                if (count($awayLogs[$league][$away]) > PoissonModel::LOOKBACK_MATCHES) {
                    array_pop($awayLogs[$league][$away]);
                }
                if (count($allLogs[$league][$home]) > PoissonModel::LOOKBACK_MATCHES) {
                    array_pop($allLogs[$league][$home]);
                }
                if (count($allLogs[$league][$away]) > PoissonModel::LOOKBACK_MATCHES) {
                    array_pop($allLogs[$league][$away]);
                }
            }
        }

        return $results;
    }

    /** Select the low-score correlation parameter by exact-score log loss on training seasons. */
    public static function selectDixonColesRho(array $trainingResults, float $step = 0.01): array
    {
        if (!$trainingResults) {
            throw new InvalidArgumentException('At least one training prediction is required.');
        }
        if ($step <= 0.0 || $step > 0.1) {
            throw new InvalidArgumentException('The rho tuning step must be greater than 0 and at most 0.1.');
        }

        $best = ['rho' => 0.0, 'exact_score_log_loss' => INF];
        $steps = (int) round(0.15 / $step);
        for ($i = -$steps; $i <= 0; $i++) {
            $rho = $i * $step;
            $logLoss = 0.0;
            foreach ($trainingResults as $r) {
                [$homeGoals, $awayGoals] = array_map('intval', explode('-', $r['score']));
                $logLoss -= log(PredictionMath::exactScoreProbability(
                    $homeGoals,
                    $awayGoals,
                    $r['expected_goals']['home'],
                    $r['expected_goals']['away'],
                    $rho
                ));
            }
            $logLoss /= count($trainingResults);
            if ($logLoss < $best['exact_score_log_loss'] - 1e-12) {
                $best = ['rho' => $rho, 'exact_score_log_loss' => $logLoss];
            }
        }
        return $best;
    }

    /** Select the Elo share by prior-season log loss; call only on training seasons. */
    public static function selectEloWeight(array $trainingResults, float $step = 0.05): array
    {
        if (!$trainingResults) {
            throw new InvalidArgumentException('At least one training prediction is required.');
        }
        if ($step <= 0.0 || $step > 1.0) {
            throw new InvalidArgumentException('The tuning step must be greater than 0 and at most 1.');
        }

        $best = ['elo_weight' => 0.5, 'log_loss' => INF, 'brier_score' => INF];
        $steps = (int) round(1.0 / $step);
        for ($i = 0; $i <= $steps; $i++) {
            $weight = min(1.0, $i * $step);
            $logLoss = 0.0;
            $brier = 0.0;
            foreach ($trainingResults as $r) {
                $p = PredictionMath::blend1x2($r['elo_probs'], $r['poisson_probs'], $weight);
                $logLoss -= log(max($p[$r['actual']], 1e-12));
                foreach (PredictionMath::OUTCOMES as $outcome) {
                    $indicator = $r['actual'] === $outcome ? 1.0 : 0.0;
                    $brier += ($p[$outcome] - $indicator) ** 2;
                }
            }
            $logLoss /= count($trainingResults);
            $brier /= count($trainingResults);
            if ($logLoss < $best['log_loss'] - 1e-12) {
                $best = ['elo_weight' => $weight, 'log_loss' => $logLoss, 'brier_score' => $brier];
            }
        }
        return $best;
    }

    public static function score(array $results): ?array
    {
        $n = count($results);
        if ($n === 0) {
            return null;
        }
        $correct = 0;
        $baseRateCorrect = 0;
        $brier = $logLoss = $baselineBrier = $baselineLogLoss = 0.0;
        $actualCounts = [];

        foreach ($results as $r) {
            if ($r['predicted'] === $r['actual']) {
                $correct++;
            }
            $baseline = $r['baseline_probs'];
            $rankedBaseline = $baseline;
            arsort($rankedBaseline);
            if (array_key_first($rankedBaseline) === $r['actual']) {
                $baseRateCorrect++;
            }
            foreach (PredictionMath::OUTCOMES as $outcome) {
                $indicator = $r['actual'] === $outcome ? 1.0 : 0.0;
                $brier += ($r['probs'][$outcome] - $indicator) ** 2;
                $baselineBrier += ($baseline[$outcome] - $indicator) ** 2;
            }
            $logLoss -= log(max($r['probs'][$r['actual']], 1e-12));
            $baselineLogLoss -= log(max($baseline[$r['actual']], 1e-12));
            $actualCounts[$r['actual']] = ($actualCounts[$r['actual']] ?? 0) + 1;
        }

        arsort($actualCounts);
        $mostCommon = array_key_first($actualCounts);
        return [
            'n_test_matches' => $n,
            'elo_weight_used' => $results[0]['elo_weight'] ?? null,
            'dixon_coles_rho_used' => $results[0]['dixon_coles_rho'] ?? null,
            'model_accuracy' => $correct / $n,
            'model_brier_score' => $brier / $n,
            'model_log_loss' => $logLoss / $n,
            'baseline_prequential_accuracy' => $baseRateCorrect / $n,
            'baseline_brier_score' => $baselineBrier / $n,
            'baseline_log_loss' => $baselineLogLoss / $n,
            'baseline_always_predict_home_win_accuracy' => ($actualCounts['home_win'] ?? 0) / $n,
            'baseline_always_predict_most_common_result_accuracy' => $actualCounts[$mostCommon] / $n,
            'most_common_result_in_test_set' => $mostCommon,
        ];
    }
}
