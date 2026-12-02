<?php

require_once __DIR__ . '/PredictionMath.php';
/**
 * Elo rating engine for club football.
 *
 * Ratings start every team at 1500 and are updated match-by-match, in
 * chronological order, using a standard Elo update with:
 *   - a home-advantage bonus added to the home team's effective rating
 *     before computing the expected result (home advantage is real and
 *     measurable in football, so ignoring it would make the model worse)
 *   - a goal-difference multiplier, so a 4-0 win moves ratings more than
 *     a 1-0 win (similar to the multiplier FiveThirtyEight's SPI and the
 *     World Football Elo Ratings use)
 *
 * This is a well-known, well-tested approach for relative team strength,
 * not a novel claim of its own. It's the backbone for the win/draw/loss
 * side of the predictor; PoissonModel.php handles the scoreline side.
 */
final class Ratings
{
    public const BASE_RATING = 1500.0;
    public const HOME_ADVANTAGE = 65.0;
    public const K_FACTOR = 28.0;

    private static function goalDiffMultiplier(int $goalDiff): float
    {
        return PredictionMath::goalDifferenceMultiplier($goalDiff);
    }

    public static function expectedScore(float $ratingA, float $ratingB): float
    {
        return PredictionMath::expectedScore($ratingA, $ratingB);
    }

    /**
     * Replays all played matches in chronological order (optionally
     * restricted to one league, and/or stopping strictly before
     * $asOfDate) and returns [ratings => [team => rating], matchesPlayed
     * => [team => count]].
     */
    public static function computeRatings(?string $asOfDate = null, ?string $leagueCode = null): array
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
        if ($leagueCode !== null) {
            $clauses[] = 'm.league_code = :league_code';
            $params['league_code'] = $leagueCode;
        }
        if ($clauses) {
            $sql .= ' WHERE ' . implode(' AND ', $clauses);
        }
        $sql .= ' ORDER BY m.match_date ASC, m.id ASC';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        $ratings = [];
        $matchesPlayed = [];

        while ($row = $stmt->fetch()) {
            $home = $row['home_name'];
            $away = $row['away_name'];
            $hg = (int) $row['home_goals'];
            $ag = (int) $row['away_goals'];

            $homeR = $ratings[$home] ?? self::BASE_RATING;
            $awayR = $ratings[$away] ?? self::BASE_RATING;

            [$ratings[$home], $ratings[$away]] = PredictionMath::updateElo(
                $homeR, $awayR, $hg, $ag, self::K_FACTOR, self::HOME_ADVANTAGE
            );
            $matchesPlayed[$home] = ($matchesPlayed[$home] ?? 0) + 1;
            $matchesPlayed[$away] = ($matchesPlayed[$away] ?? 0) + 1;
        }

        return [$ratings, $matchesPlayed];
    }

    /**
     * Converts two Elo ratings into 1X2 probabilities. Elo's logistic
     * function gives expected score E(home) = P(home) + 0.5 * P(draw).
     * Draws are modelled with a calibrated Gaussian function centered at rating parity,
     * ensuring mathematical consistency without artificially deflating home win probability:
     * P(home) = E(home) - 0.5 * P(draw) and P(away) = (1 - E(home)) - 0.5 * P(draw).
     */
    public static function winDrawLossFromElo(float $ratingHome, float $ratingAway): array
    {
        return PredictionMath::eloProbabilities($ratingHome, $ratingAway, self::HOME_ADVANTAGE);
    }
}
