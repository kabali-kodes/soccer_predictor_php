<?php
/** Queries over stored match history: one team's record, and head-to-head. */
final class History
{
    public static function teamHistory(string $teamInput, int $lastN = 10): array
    {
        $team = Predictor::resolveTeamName($teamInput);
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            "SELECT m.match_date, m.league_name, m.season,
                    ht.name AS home_name, at.name AS away_name,
                    m.home_goals, m.away_goals
             FROM matches m
             JOIN teams ht ON ht.id = m.home_team_id
             JOIN teams at ON at.id = m.away_team_id
             WHERE ht.name = :team OR at.name = :team2
             ORDER BY m.match_date DESC, m.id DESC"
        );
        $stmt->execute(['team' => $team, 'team2' => $team]);
        $rows = $stmt->fetchAll();

        $wins = $draws = $losses = $goalsFor = $goalsAgainst = 0;
        $recent = [];

        foreach ($rows as $r) {
            $isHome = $r['home_name'] === $team;
            $gf = $isHome ? (int) $r['home_goals'] : (int) $r['away_goals'];
            $ga = $isHome ? (int) $r['away_goals'] : (int) $r['home_goals'];
            $goalsFor += $gf;
            $goalsAgainst += $ga;

            if ($gf > $ga) {
                $result = 'W';
                $wins++;
            } elseif ($gf === $ga) {
                $result = 'D';
                $draws++;
            } else {
                $result = 'L';
                $losses++;
            }

            if (count($recent) < $lastN) {
                $opponent = $isHome ? $r['away_name'] : $r['home_name'];
                $recent[] = [
                    'date' => $r['match_date'],
                    'league' => $r['league_name'],
                    'season' => $r['season'],
                    'venue' => $isHome ? 'vs' : 'at',
                    'opponent' => $opponent,
                    'score' => "{$gf}-{$ga}",
                    'result' => $result,
                ];
            }
        }

        $formOldestToNewest = implode('', array_reverse(array_column($recent, 'result')));

        return [
            'team' => $team,
            'total_matches' => count($rows),
            'record' => ['wins' => $wins, 'draws' => $draws, 'losses' => $losses],
            'goals' => ['for' => $goalsFor, 'against' => $goalsAgainst, 'difference' => $goalsFor - $goalsAgainst],
            'recent_form' => $recent,
            'recent_form_string' => $formOldestToNewest,
        ];
    }

    public static function headToHead(string $teamAInput, string $teamBInput, int $lastN = 10): array
    {
        $teamA = Predictor::resolveTeamName($teamAInput);
        $teamB = Predictor::resolveTeamName($teamBInput);
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            "SELECT m.match_date, m.league_name, m.season,
                    ht.name AS home_name, at.name AS away_name,
                    m.home_goals, m.away_goals
             FROM matches m
             JOIN teams ht ON ht.id = m.home_team_id
             JOIN teams at ON at.id = m.away_team_id
             WHERE (ht.name = :a1 AND at.name = :b1) OR (ht.name = :b2 AND at.name = :a2)
             ORDER BY m.match_date DESC, m.id DESC"
        );
        $stmt->execute(['a1' => $teamA, 'b1' => $teamB, 'b2' => $teamB, 'a2' => $teamA]);
        $rows = $stmt->fetchAll();

        $aWins = $bWins = $draws = 0;
        $meetings = [];

        foreach ($rows as $i => $r) {
            $hg = (int) $r['home_goals'];
            $ag = (int) $r['away_goals'];
            if ($hg === $ag) {
                $draws++;
                $winner = null;
            } else {
                $winner = $hg > $ag ? $r['home_name'] : $r['away_name'];
                if ($winner === $teamA) {
                    $aWins++;
                } else {
                    $bWins++;
                }
            }
            if ($i < $lastN) {
                $meetings[] = [
                    'date' => $r['match_date'],
                    'season' => $r['season'],
                    'league' => $r['league_name'],
                    'home' => $r['home_name'],
                    'away' => $r['away_name'],
                    'score' => "{$hg}-{$ag}",
                    'winner' => $winner,
                ];
            }
        }

        return [
            'team_a' => $teamA,
            'team_b' => $teamB,
            'total_meetings' => count($rows),
            'wins' => [$teamA => $aWins, $teamB => $bWins, 'draws' => $draws],
            'recent_meetings' => $meetings,
        ];
    }

    /**
     * Returns upcoming (unplayed) scheduled fixtures, optionally filtered by
     * league code and/or team name (resolved fuzzily), ordered chronologically.
     */
    public static function upcomingFixtures(
        ?string $leagueCode = null,
        ?string $teamInput = null,
        int $limit = 1500
    ): array {
        $pdo = Database::connection();
        $clauses = [];
        $params = [];

        if ($leagueCode !== null && $leagueCode !== '') {
            $clauses[] = 'f.league_code = :league';
            $params['league'] = $leagueCode;
        }

        if ($teamInput !== null && trim($teamInput) !== '') {
            $resolvedTeam = Predictor::resolveTeamName($teamInput);
            $clauses[] = '(ht.name = :team1 OR at.name = :team2)';
            $params['team1'] = $resolvedTeam;
            $params['team2'] = $resolvedTeam;
        }

        $sql = "SELECT f.id, f.season, f.league_code, f.league_name, f.round_name,
                       f.match_date, f.match_time, ht.name AS home_team, at.name AS away_team
                FROM fixtures f
                JOIN teams ht ON ht.id = f.home_team_id
                JOIN teams at ON at.id = f.away_team_id";
        if ($clauses) {
            $sql .= ' WHERE ' . implode(' AND ', $clauses);
        }
        $limit = max(1, min(2000, $limit));
        $sql .= " ORDER BY f.match_date ASC, COALESCE(f.match_time, '23:59') ASC, f.id ASC LIMIT {$limit}";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
}
