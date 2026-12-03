<?php

require_once __DIR__ . '/PredictionMath.php';
/**
 * Combines the Elo model (Ratings.php) and the Poisson goal model
 * (PoissonModel.php) into one prediction, and resolves team names the user
 * types loosely (e.g. "Arsenal") against the full names stored in the
 * database (e.g. "Arsenal FC").
 *
 * IMPORTANT — read this before trusting any number this file produces:
 * Football outcomes have a large amount of genuine randomness (a deflected
 * shot, a refereeing decision, a missed penalty). Historically, even the
 * best publicly known statistical models and professional bookmakers'
 * closing odds get the 1X2 result right roughly 50-55% of the time across
 * a full season of fixtures, and rarely above ~60% even for the most
 * lopsided-looking matches. Nothing in this system produces 99.9% accuracy
 * on match outcomes — see Backtest.php for this model's own measured
 * accuracy on real held-out matches, and treat every probability below as
 * a genuine probability, not a near-certainty.
 */
final class Predictor
{
    public const ELO_WEIGHT = 0.50; // Retained for held-out 1X2 pick accuracy; 0.45 yields one fewer correct pick across 2025-27.

    private const NICKNAMES = [
        'man utd' => 'Manchester United FC',
        'man united' => 'Manchester United FC',
        'man city' => 'Manchester City FC',
        'spurs' => 'Tottenham Hotspur FC',
        'psg' => 'Paris Saint-Germain FC',
        'inter' => 'FC Internazionale Milano',
        'barca' => 'FC Barcelona',
        'real madrid' => 'Real Madrid CF',
        'atletico' => 'Club Atlético de Madrid',
        'atletico madrid' => 'Club Atlético de Madrid',
        'bayern' => 'FC Bayern München',
        'dortmund' => 'Borussia Dortmund',
    ];

    public static function allTeamNames(): array
    {
        $pdo = Database::connection();
        return array_column($pdo->query('SELECT name FROM teams ORDER BY name')->fetchAll(), 'name');
    }

    /**
     * Matches loose user input ("arsenal", "man utd") to the exact team
     * name stored in the database ("Arsenal FC", "Manchester United FC").
     * Throws InvalidArgumentException with suggestions if nothing matches
     * well enough.
     */
    public static function resolveTeamName(string $userInput): string
    {
        $names = self::allTeamNames();
        $lowered = mb_strtolower(trim($userInput));

        foreach ($names as $n) {
            if (mb_strtolower($n) === $lowered) {
                return $n;
            }
        }

        if (isset(self::NICKNAMES[$lowered]) && in_array(self::NICKNAMES[$lowered], $names, true)) {
            return self::NICKNAMES[$lowered];
        }

        $substringHits = array_values(array_filter(
            $names,
            fn ($n) => str_contains(mb_strtolower($n), $lowered)
        ));
        if (count($substringHits) === 1) {
            return $substringHits[0];
        }

        $candidates = $substringHits ?: $names;
        $scored = [];
        foreach ($candidates as $n) {
            similar_text($lowered, mb_strtolower($n), $pct);
            $scored[] = [$pct / 100.0, $n];
        }
        usort($scored, fn ($a, $b) => $b[0] <=> $a[0]);

        if ($scored) {
            [$bestRatio, $bestName] = $scored[0];
            $secondRatio = $scored[1][0] ?? 0.0;
            if ($bestRatio >= 0.5 && ($bestRatio - $secondRatio) >= 0.08) {
                return $bestName;
            }
        }

        $suggestions = array_map(fn ($s) => $s[1], array_slice($scored, 0, 5));
        $list = $suggestions ? implode(', ', $suggestions) : '(no close matches found)';
        throw new InvalidArgumentException(
            "Couldn't find a unique team match for '{$userInput}'. Did you mean: {$list}?"
        );
    }

    private static function latestLeagueCode(string $team, ?string $asOfDate = null): ?string
    {
        $pdo = Database::connection();
        $sql = "SELECT m.league_code FROM matches m
                JOIN teams t ON t.id = m.home_team_id OR t.id = m.away_team_id
                WHERE t.name = :team";
        $params = ['team' => $team];
        if ($asOfDate !== null) {
            $sql .= ' AND m.match_date < :as_of_date';
            $params['as_of_date'] = $asOfDate;
        }
        $sql .= ' ORDER BY m.match_date DESC, m.id DESC LIMIT 1';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $league = $stmt->fetchColumn();
        return $league === false ? null : (string) $league;
    }

    /** Uses league-specific scoring rates when both teams share a league context. */
    public static function inferLeagueCode(string $homeTeam, string $awayTeam, ?string $asOfDate = null): ?string
    {
        $homeLeague = self::latestLeagueCode($homeTeam, $asOfDate);
        $awayLeague = self::latestLeagueCode($awayTeam, $asOfDate);
        return $homeLeague !== null && $homeLeague === $awayLeague ? $homeLeague : null;
    }

    public static function predictMatch(
        string $homeInput,
        string $awayInput,
        ?string $asOfDate = null,
        ?string $leagueCode = null
    ): array {
        $home = self::resolveTeamName($homeInput);
        $away = self::resolveTeamName($awayInput);
        $leagueCode ??= self::inferLeagueCode($home, $away, $asOfDate);

        [$eloRatings, $matchesPlayed] = Ratings::computeRatings($asOfDate);
        if (!isset($eloRatings[$home]) || !isset($eloRatings[$away])) {
            $missing = !isset($eloRatings[$home]) ? $home : $away;
            throw new RuntimeException("No rating history available yet for '{$missing}'");
        }

        $eloProbs = Ratings::winDrawLossFromElo($eloRatings[$home], $eloRatings[$away]);

        [$matrix, $xgHome, $xgAway] = PoissonModel::predictScorelineMatrix($home, $away, $asOfDate, 40, $leagueCode);
        $poissonSummary = PoissonModel::summarizeMatrix($matrix);

        $blended = PredictionMath::blend1x2($eloProbs, $poissonSummary, self::ELO_WEIGHT);

        arsort($blended);
        $favoriteLabel = array_key_first($blended);
        $favoriteProb = $blended[$favoriteLabel];

        return [
            'home_team' => $home,
            'away_team' => $away,
            'league_code' => $leagueCode,
            'elo_ratings' => [$home => round($eloRatings[$home]), $away => round($eloRatings[$away])],
            'elo_matches_played' => [
                $home => $matchesPlayed[$home] ?? 0,
                $away => $matchesPlayed[$away] ?? 0,
            ],
            'elo_probs' => $eloProbs,
            'poisson_probs' => [
                'home_win' => $poissonSummary['home_win'],
                'draw' => $poissonSummary['draw'],
                'away_win' => $poissonSummary['away_win'],
            ],
            'expected_goals' => ['home' => round($xgHome, 2), 'away' => round($xgAway, 2)],
            'most_likely_scoreline' => $poissonSummary['most_likely_score'],
            'most_likely_scoreline_prob' => $poissonSummary['most_likely_score_prob'],
            'btts_yes_prob' => $poissonSummary['btts_yes'],
            'over_2_5_goals_prob' => $poissonSummary['over_2_5_goals'],
            'blended_probs' => $blended,
            'favorite' => $favoriteLabel,
            'favorite_prob' => $favoriteProb,
        ];
    }
}
