<?php
/**
 * Shared pure prediction math used by both live predictions and backtests.
 */
final class PredictionMath
{
    public const OUTCOMES = ['home_win', 'draw', 'away_win'];
    public const HOME_ADVANTAGE = 65.0;
    public const K_FACTOR = 28.0;
    // At the model cap (5.0 xG), the omitted Poisson tail above 12 is about 0.2%.
    public const MAX_GOALS = 12;

    public static function expectedScore(float $ratingA, float $ratingB): float
    {
        return 1.0 / (1.0 + 10 ** (($ratingB - $ratingA) / 400.0));
    }

    public static function goalDifferenceMultiplier(int $goalDifference): float
    {
        $goals = abs($goalDifference);
        return $goals <= 1 ? 1.0 : log($goals) * 0.7 + 1.0;
    }

    public static function updateElo(
        float $ratingHome,
        float $ratingAway,
        int $homeGoals,
        int $awayGoals,
        float $kFactor = self::K_FACTOR,
        float $homeAdvantage = self::HOME_ADVANTAGE
    ): array {
        $expectedHome = self::expectedScore($ratingHome + $homeAdvantage, $ratingAway);
        $actualHome = $homeGoals > $awayGoals ? 1.0 : ($homeGoals === $awayGoals ? 0.5 : 0.0);
        $delta = $kFactor * self::goalDifferenceMultiplier($homeGoals - $awayGoals) * ($actualHome - $expectedHome);
        return [$ratingHome + $delta, $ratingAway - $delta];
    }

    public static function eloProbabilities(
        float $ratingHome,
        float $ratingAway,
        float $homeAdvantage = self::HOME_ADVANTAGE
    ): array {
        $difference = ($ratingHome + $homeAdvantage) - $ratingAway;
        $expectedHome = self::expectedScore($ratingHome + $homeAdvantage, $ratingAway);
        $draw = 0.26 * exp(-($difference ** 2) / (2.0 * (250.0 ** 2)));
        $home = max(0.01, $expectedHome - 0.5 * $draw);
        $away = max(0.01, (1.0 - $expectedHome) - 0.5 * $draw);
        $sum = $home + $draw + $away;
        return ['home_win' => $home / $sum, 'draw' => $draw / $sum, 'away_win' => $away / $sum];
    }

    public static function poissonPmf(int $goals, float $expectedGoals): float
    {
        if ($expectedGoals <= 0.0) {
            return $goals === 0 ? 1.0 : 0.0;
        }
        $factorial = 1.0;
        for ($i = 2; $i <= $goals; $i++) {
            $factorial *= $i;
        }
        return exp(-$expectedGoals) * ($expectedGoals ** $goals) / $factorial;
    }

    private static function dixonColesTau(int $homeGoals, int $awayGoals, float $xgHome, float $xgAway, float $rho): float
    {
        if ($homeGoals === 0 && $awayGoals === 0) {
            return 1.0 - ($xgHome * $xgAway * $rho);
        }
        if ($homeGoals === 0 && $awayGoals === 1) {
            return 1.0 + ($xgHome * $rho);
        }
        if ($homeGoals === 1 && $awayGoals === 0) {
            return 1.0 + ($xgAway * $rho);
        }
        if ($homeGoals === 1 && $awayGoals === 1) {
            return 1.0 - $rho;
        }
        return 1.0;
    }

    public static function scorelineMatrix(float $xgHome, float $xgAway, float $rho = 0.0): array
    {
        $xgHome = min(max($xgHome, 0.15), 5.0);
        $xgAway = min(max($xgAway, 0.15), 5.0);
        $matrix = [];
        $total = 0.0;
        for ($i = 0; $i <= self::MAX_GOALS; $i++) {
            $matrix[$i] = [];
            for ($j = 0; $j <= self::MAX_GOALS; $j++) {
                $p = self::poissonPmf($i, $xgHome) * self::poissonPmf($j, $xgAway);
                $p *= self::dixonColesTau($i, $j, $xgHome, $xgAway, $rho);
                $matrix[$i][$j] = $p;
                $total += $p;
            }
        }
        if ($total > 0.0) {
            for ($i = 0; $i <= self::MAX_GOALS; $i++) {
                for ($j = 0; $j <= self::MAX_GOALS; $j++) {
                    $matrix[$i][$j] /= $total;
                }
            }
        }
        return $matrix;
    }

    public static function poissonResultProbabilities(float $xgHome, float $xgAway, float $rho = 0.0): array
    {
        $matrix = self::scorelineMatrix($xgHome, $xgAway, $rho);
        $home = $draw = $away = 0.0;
        foreach ($matrix as $i => $row) {
            foreach ($row as $j => $p) {
                if ($i > $j) {
                    $home += $p;
                } elseif ($i === $j) {
                    $draw += $p;
                } else {
                    $away += $p;
                }
            }
        }
        return ['home_win' => $home, 'draw' => $draw, 'away_win' => $away];
    }

    /** Exact untruncated Dixon-Coles probability for parameter fitting. */
    public static function exactScoreProbability(int $homeGoals, int $awayGoals, float $xgHome, float $xgAway, float $rho): float
    {
        $xgHome = min(max($xgHome, 0.15), 5.0);
        $xgAway = min(max($xgAway, 0.15), 5.0);
        $p = self::poissonPmf($homeGoals, $xgHome) * self::poissonPmf($awayGoals, $xgAway);
        return max(1e-15, $p * self::dixonColesTau($homeGoals, $awayGoals, $xgHome, $xgAway, $rho));
    }

    public static function blend1x2(array $elo, array $poisson, float $eloWeight): array
    {
        $eloWeight = min(max($eloWeight, 0.0), 1.0);
        $poissonWeight = 1.0 - $eloWeight;
        $blended = [];
        foreach (self::OUTCOMES as $outcome) {
            $blended[$outcome] = $eloWeight * $elo[$outcome] + $poissonWeight * $poisson[$outcome];
        }
        $sum = array_sum($blended);
        if ($sum > 0.0) {
            foreach ($blended as $outcome => $probability) {
                $blended[$outcome] = $probability / $sum;
            }
        }
        return $blended;
    }

    /** Laplace-smoothed outcome rates based only on results already observed. */
    public static function smoothedResultRates(array $counts, float $prior = 1.0): array
    {
        $denominator = array_sum($counts) + (3.0 * $prior);
        $rates = [];
        foreach (self::OUTCOMES as $outcome) {
            $rates[$outcome] = (($counts[$outcome] ?? 0) + $prior) / $denominator;
        }
        return $rates;
    }
}
