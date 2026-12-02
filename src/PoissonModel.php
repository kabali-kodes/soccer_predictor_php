<?php

require_once __DIR__ . '/PredictionMath.php';
/**
 * Dixon-Coles-style Poisson goal model.
 *
 * Each team gets an attack strength and a defense strength, estimated from
 * its own recent scored/conceded goals relative to the league average. Two
 * teams' strengths combine into expected goals for a specific fixture, and
 * a Poisson distribution over scorelines gives scoreline probabilities
 * directly — which is what lets this model answer "what's the most likely
 * final score", not just win/draw/loss.
 *
 * This is a simplified version of the well-known Dixon & Coles (1997) model
 * (it includes their low-score correlation adjustment, for an implementation that's easy to read and extend) — it is
 * NOT a proprietary breakthrough, just a standard, reasonably solid
 * statistical approach to goal-based football prediction.
 */
final class PoissonModel
{
    public const MAX_GOALS = PredictionMath::MAX_GOALS;
    public const LOOKBACK_MATCHES = 40;
    public const TIME_DECAY = 0.97;
    public const BAYESIAN_SHRINKAGE = 3.5;
    public const OVERALL_FORM_BLEND = 0.35;
    public const DIXON_COLES_RHO = -0.05; // Selected by exact-score log loss on 2022-23 through 2024-25.

    private static function poissonPmf(int $k, float $lambda): float
    {
        return PredictionMath::poissonPmf($k, $lambda);
    }

    /**
     * Returns [strengths => [team => [...]], league => [league_avg_home, league_avg_away]]
     * computed from each team's most recent $lookbackMatches played matches
     * in the selected league (or all leagues if omitted), strictly before $asOfDate.
     */
    public static function teamStrengths(?string $asOfDate = null, int $lookbackMatches = self::LOOKBACK_MATCHES, ?string $leagueCode = null): array
    {
        $pdo = Database::connection();
        $sql = "SELECT m.match_date, ht.name AS home_name, at.name AS away_name,
                       m.home_goals, m.away_goals
                FROM matches m
                JOIN teams ht ON ht.id = m.home_team_id
                JOIN teams at ON at.id = m.away_team_id";
        $clauses = [];
        $params = [];
        if ($asOfDate !== null) {
            $clauses[] = 'm.match_date < :as_of_date';
            $params['as_of_date'] = $asOfDate;
        }
        if ($leagueCode !== null && $leagueCode !== '') {
            $clauses[] = 'm.league_code = :league_code';
            $params['league_code'] = $leagueCode;
        }
        if ($clauses) {
            $sql .= ' WHERE ' . implode(' AND ', $clauses);
        }
        $sql .= ' ORDER BY m.match_date ASC, m.id ASC';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $n = count($rows) ?: 1;
        $totalHomeGoals = 0;
        $totalAwayGoals = 0;
        foreach ($rows as $r) {
            $totalHomeGoals += (int) $r['home_goals'];
            $totalAwayGoals += (int) $r['away_goals'];
        }
        $leagueAvgHome = $totalHomeGoals / $n;
        $leagueAvgAway = $totalAwayGoals / $n;

        // Per-team recent match logs (venue-specific and all-venue), most recent first.
        $homeLogs = [];
        $awayLogs = [];
        $allLogs = [];
        for ($i = count($rows) - 1; $i >= 0; $i--) {
            $r = $rows[$i];
            $hg = (int) $r['home_goals'];
            $ag = (int) $r['away_goals'];
            $homeLogs[$r['home_name']][] = [$hg, $ag];
            $awayLogs[$r['away_name']][] = [$ag, $hg];
            $allLogs[$r['home_name']][] = [$hg, $ag, true];
            $allLogs[$r['away_name']][] = [$ag, $hg, false];
        }

        $teams = array_unique(array_merge(array_keys($homeLogs), array_keys($awayLogs)));
        $strengths = [];
        $blend = self::OVERALL_FORM_BLEND;
        foreach ($teams as $team) {
            $h = array_slice($homeLogs[$team] ?? [], 0, $lookbackMatches);
            $a = array_slice($awayLogs[$team] ?? [], 0, $lookbackMatches);
            $all = array_slice($allLogs[$team] ?? [], 0, $lookbackMatches);

            [$attH, $defH] = self::calcWeightedStrengths($h, $leagueAvgHome, $leagueAvgAway);
            [$attA, $defA] = self::calcWeightedStrengths($a, $leagueAvgAway, $leagueAvgHome);
            [$attAll, $defAll] = self::calcOverallNormalizedStrengths($all, $leagueAvgHome, $leagueAvgAway);

            $strengths[$team] = [
                'attack_home' => (1.0 - $blend) * $attH + $blend * $attAll,
                'defense_home' => (1.0 - $blend) * $defH + $blend * $defAll,
                'attack_away' => (1.0 - $blend) * $attA + $blend * $attAll,
                'defense_away' => (1.0 - $blend) * $defA + $blend * $defAll,
                'matches_used' => count($all),
            ];
        }

        return [$strengths, ['league_avg_home' => $leagueAvgHome, 'league_avg_away' => $leagueAvgAway]];
    }

    /**
     * Calculates venue-normalized attack and defense strengths across all recent matches
     * (home and away) so the latest scores always inform predictions regardless of venue.
     */
    public static function calcOverallNormalizedStrengths(array $logs, float $leagueAvgHome, float $leagueAvgAway): array
    {
        $m = count($logs);
        if ($m === 0) {
            return [1.0, 1.0];
        }
        $wSum = 0.0;
        $scoredRatioW = 0.0;
        $concededRatioW = 0.0;
        for ($idx = 0; $idx < $m; $idx++) {
            [$scored, $conceded, $isHome] = $logs[$idx];
            $expScored = $isHome ? $leagueAvgHome : $leagueAvgAway;
            $expConceded = $isHome ? $leagueAvgAway : $leagueAvgHome;
            $w = self::TIME_DECAY ** $idx;
            $wSum += $w;
            $scoredRatioW += $w * ($expScored > 0 ? $scored / $expScored : 1.0);
            $concededRatioW += $w * ($expConceded > 0 ? $conceded / $expConceded : 1.0);
        }
        $shrink = self::BAYESIAN_SHRINKAGE;
        $att = ($scoredRatioW + $shrink) / ($wSum + $shrink);
        $def = ($concededRatioW + $shrink) / ($wSum + $shrink);
        return [$att, $def];
    }

    /**
     * Calculates attack and defense strengths applying exponential time decay (recency weighting)
     * and Bayesian shrinkage towards the league average benchmark (1.0).
     */
    public static function calcWeightedStrengths(array $pairs, float $baseScored, float $baseConceded): array
    {
        $m = count($pairs);
        if ($m === 0) {
            return [1.0, 1.0];
        }
        $wSum = 0.0;
        $scoredW = 0.0;
        $concededW = 0.0;
        for ($idx = 0; $idx < $m; $idx++) {
            $w = self::TIME_DECAY ** $idx;
            $wSum += $w;
            $scoredW += $w * $pairs[$idx][0];
            $concededW += $w * $pairs[$idx][1];
        }
        $shrink = self::BAYESIAN_SHRINKAGE;
        $att = ($scoredW + $shrink * $baseScored) / ($wSum * $baseScored + $shrink * $baseScored);
        $def = ($concededW + $shrink * $baseConceded) / ($wSum * $baseConceded + $shrink * $baseConceded);
        return [$att, $def];
    }

    private static function avgFirst(array $pairs): float
    {
        $sum = 0;
        foreach ($pairs as [$x, ]) {
            $sum += $x;
        }
        return $sum / count($pairs);
    }

    private static function avgSecond(array $pairs): float
    {
        $sum = 0;
        foreach ($pairs as [, $y]) {
            $sum += $y;
        }
        return $sum / count($pairs);
    }

    /**
     * Returns [matrix, expectedHomeGoals, expectedAwayGoals, strengthsUsed]
     * where matrix[i][j] = P(home scores i, away scores j).
     */
    public static function predictScorelineMatrix(
        string $homeTeam,
        string $awayTeam,
        ?string $asOfDate = null,
        int $lookbackMatches = self::LOOKBACK_MATCHES,
        ?string $leagueCode = null
    ): array {
        [$strengths, $league] = self::teamStrengths($asOfDate, $lookbackMatches, $leagueCode);

        $homeS = $strengths[$homeTeam] ?? null;
        $awayS = $strengths[$awayTeam] ?? null;
        if ($homeS === null || $awayS === null) {
            $missing = $homeS === null ? $homeTeam : $awayTeam;
            throw new RuntimeException("No match history found for '{$missing}'");
        }

        $xgHome = $league['league_avg_home'] * $homeS['attack_home'] * $awayS['defense_away'];
        $xgAway = $league['league_avg_away'] * $awayS['attack_away'] * $homeS['defense_home'];
        $xgHome = min(max($xgHome, 0.15), 5.0);
        $xgAway = min(max($xgAway, 0.15), 5.0);

        $matrix = PredictionMath::scorelineMatrix($xgHome, $xgAway, self::DIXON_COLES_RHO);

        return [$matrix, $xgHome, $xgAway, ['home' => $homeS, 'away' => $awayS]];
    }

    /** Derives 1X2, most likely scoreline, BTTS and over/under 2.5 from the grid. */
    public static function summarizeMatrix(array $matrix): array
    {
        $n = count($matrix);
        $homeWin = $draw = $awayWin = 0.0;
        $bestI = $bestJ = 0;
        $bestP = -1.0;
        $bttsYes = 0.0;
        $over25 = 0.0;

        for ($i = 0; $i < $n; $i++) {
            for ($j = 0; $j < $n; $j++) {
                $p = $matrix[$i][$j];
                if ($i > $j) {
                    $homeWin += $p;
                } elseif ($i === $j) {
                    $draw += $p;
                } else {
                    $awayWin += $p;
                }
                if ($p > $bestP) {
                    $bestI = $i;
                    $bestJ = $j;
                    $bestP = $p;
                }
                if ($i > 0 && $j > 0) {
                    $bttsYes += $p;
                }
                if ($i + $j > 2.5) {
                    $over25 += $p;
                }
            }
        }

        return [
            'home_win' => $homeWin,
            'draw' => $draw,
            'away_win' => $awayWin,
            'most_likely_score' => [$bestI, $bestJ],
            'most_likely_score_prob' => $bestP,
            'btts_yes' => $bttsYes,
            'over_2_5_goals' => $over25,
        ];
    }
}
