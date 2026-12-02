<?php
/**
 * Loads the real historical season files in data/raw/*.json into MySQL.
 *
 * Source: openfootball/football.json (https://github.com/openfootball/football.json),
 * a public dataset of real, completed match results. Only matches with a
 * final score are imported — a file that also lists future fixtures with no
 * score yet simply has nothing to import for those rows.
 *
 * Seasons covered: 2022-23 through 2026-27 (all 5 European top-flight leagues).
 * The 2026-27 season files include partial results (the season is in progress),
 * so only matches with a completed score are imported.
 *
 * Run: php import.php
 */
require __DIR__ . '/src/Database.php';

function normalizeTeamName(string $name): string
{
    $n = mb_strtolower($name);
    foreach ([' fc', ' afc', ' cf', ' cfc', ' sc', ' ac', ' bc'] as $suffix) {
        if (str_ends_with($n, $suffix)) {
            $n = substr($n, 0, -strlen($suffix));
            break;
        }
    }
    $n = preg_replace('/[^a-z0-9]+/', ' ', $n);
    return trim($n);
}

const LEAGUE_NAMES = [
    'en.1' => 'Premier League (England)',
    'es.1' => 'La Liga (Spain)',
    'de.1' => 'Bundesliga (Germany)',
    'it.1' => 'Serie A (Italy)',
    'fr.1' => 'Ligue 1 (France)',
];

$pdo = Database::connection();

// Ensure upcoming fixtures table exists on existing installations.
$pdo->exec(
    "CREATE TABLE IF NOT EXISTS fixtures (
        id INT AUTO_INCREMENT PRIMARY KEY,
        season VARCHAR(10) NOT NULL,
        league_code VARCHAR(10) NOT NULL,
        league_name VARCHAR(60) NOT NULL,
        round_name VARCHAR(40) NOT NULL DEFAULT '',
        match_date DATE NOT NULL,
        match_time VARCHAR(10) DEFAULT NULL,
        home_team_id INT NOT NULL,
        away_team_id INT NOT NULL,
        FOREIGN KEY (home_team_id) REFERENCES teams(id),
        FOREIGN KEY (away_team_id) REFERENCES teams(id),
        INDEX idx_fixture_date (match_date),
        INDEX idx_fixture_league (league_code),
        INDEX idx_fixture_season (season)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
);

echo "Resetting tables...\n";
$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
$pdo->exec('TRUNCATE TABLE fixtures');
$pdo->exec('TRUNCATE TABLE matches');
$pdo->exec('TRUNCATE TABLE teams');
$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

$teamIds = [];
$insertTeam = $pdo->prepare('INSERT INTO teams (name, norm_name) VALUES (:name, :norm)');
$insertMatch = $pdo->prepare(
    'INSERT INTO matches (season, league_code, league_name, match_date,
        home_team_id, away_team_id, home_goals, away_goals)
     VALUES (:season, :league_code, :league_name, :match_date,
        :home_id, :away_id, :home_goals, :away_goals)'
);
$insertFixture = $pdo->prepare(
    'INSERT INTO fixtures (season, league_code, league_name, round_name, match_date, match_time,
        home_team_id, away_team_id)
     VALUES (:season, :league_code, :league_name, :round_name, :match_date, :match_time,
        :home_id, :away_id)'
);

function getTeamId(PDO $pdo, PDOStatement $insertTeam, array &$teamIds, string $name): int
{
    if (isset($teamIds[$name])) {
        return $teamIds[$name];
    }
    $insertTeam->execute(['name' => $name, 'norm' => normalizeTeamName($name)]);
    $id = (int) $pdo->lastInsertId();
    $teamIds[$name] = $id;
    return $id;
}

$files = glob(__DIR__ . '/data/raw/*.json');
sort($files);

$loadedFiles = 0;
$totalMatches = 0;
$skippedFuture = 0;

$pdo->beginTransaction();

foreach ($files as $path) {
    $fname = basename($path);
    if (!preg_match('/^(?<season>\d{4}-\d{2})_(?<league>[a-z]+\.\d)\.json$/', $fname, $m)) {
        continue;
    }
    $season = $m['season'];
    $leagueCode = $m['league'];

    $payload = json_decode(file_get_contents($path), true);
    $leagueName = LEAGUE_NAMES[$leagueCode] ?? $leagueCode;
    $countThisFile = 0;

    foreach ($payload['matches'] ?? [] as $match) {
        $score = $match['score'] ?? null;
        $ft = null;
        if (is_array($score)) {
            if (isset($score['ft']) && is_array($score['ft']) && count($score['ft']) === 2) {
                $ft = $score['ft'];
            } elseif (array_is_list($score) && count($score) === 2 && is_numeric($score[0]) && is_numeric($score[1])) {
                // Some openfootball files store 0-0 draws as flat [0, 0] arrays.
                $ft = $score;
            }
        }
        $homeId = getTeamId($pdo, $insertTeam, $teamIds, $match['team1']);
        $awayId = getTeamId($pdo, $insertTeam, $teamIds, $match['team2']);

        if ($ft === null) {
            $insertFixture->execute([
                'season' => $season,
                'league_code' => $leagueCode,
                'league_name' => $leagueName,
                'round_name' => (string) ($match['round'] ?? ''),
                'match_date' => $match['date'],
                'match_time' => isset($match['time']) && $match['time'] !== '' ? (string) $match['time'] : null,
                'home_id' => $homeId,
                'away_id' => $awayId,
            ]);
            $skippedFuture++;
            continue;
        }
        $homeGoals = (int) $ft[0];
        $awayGoals = (int) $ft[1];

        $insertMatch->execute([
            'season' => $season,
            'league_code' => $leagueCode,
            'league_name' => $leagueName,
            'match_date' => $match['date'],
            'home_id' => $homeId,
            'away_id' => $awayId,
            'home_goals' => $homeGoals,
            'away_goals' => $awayGoals,
        ]);
        $countThisFile++;
    }

    $loadedFiles++;
    $totalMatches += $countThisFile;
    echo "  loaded {$fname}: {$countThisFile} played matches\n";
}

$pdo->commit();

echo "\nDone. {$loadedFiles} season files loaded, {$totalMatches} played matches "
    . "stored, {$skippedFuture} upcoming fixtures stored.\n";
echo 'Teams: ' . count($teamIds) . "\n";
