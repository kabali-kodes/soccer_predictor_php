<?php
/**
 * Single JSON API endpoint for the frontend. All responses are
 * {"ok": true, "data": ...} or {"ok": false, "error": "..."}.
 *
 * Actions (via ?action=):
 *   teams            -> list of known team names (optional &league=en.1)
 *   search_teams     -> teams whose name contains &q= (for the autocomplete box)
 *   predict          -> &home=...&away=... (optional &league=en.1)
 *   history          -> &team=...&last=10
 *   h2h              -> &team_a=...&team_b=...&last=10
 *   fixtures         -> upcoming fixtures (optional &league=en.1, &team=..., &limit=1500)
 *   backtest         -> &season=2026-27 (optional, defaults to Backtest::DEFAULT_TEST_SEASON)
 */
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require __DIR__ . '/../src/Database.php';
require __DIR__ . '/../src/Ratings.php';
require __DIR__ . '/../src/PoissonModel.php';
require __DIR__ . '/../src/Predictor.php';
require __DIR__ . '/../src/History.php';
require __DIR__ . '/../src/Backtest.php';

function respond(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function fail(string $message, int $status = 400): void
{
    respond(['ok' => false, 'error' => $message], $status);
}

$action = $_GET['action'] ?? '';

try {
    switch ($action) {
        case 'teams': {
            $league = $_GET['league'] ?? null;
            $pdo = Database::connection();
            if ($league) {
                $stmt = $pdo->prepare(
                    'SELECT DISTINCT t.name FROM teams t
                     JOIN matches m ON m.home_team_id = t.id OR m.away_team_id = t.id
                     WHERE m.league_code = :league ORDER BY t.name'
                );
                $stmt->execute(['league' => $league]);
                $rows = $stmt->fetchAll();
            } else {
                $rows = $pdo->query('SELECT name FROM teams ORDER BY name')->fetchAll();
            }
            respond(['ok' => true, 'data' => array_column($rows, 'name')]);
            break;
        }

        case 'leagues': {
            $pdo = Database::connection();
            $rows = $pdo->query(
                'SELECT DISTINCT league_code, league_name FROM matches ORDER BY league_name'
            )->fetchAll();
            respond(['ok' => true, 'data' => $rows]);
            break;
        }

        case 'search_teams': {
            $q = mb_strtolower(trim($_GET['q'] ?? ''));
            if ($q === '') {
                respond(['ok' => true, 'data' => []]);
            }
            $names = Predictor::allTeamNames();
            $matches = array_values(array_filter($names, fn ($n) => str_contains(mb_strtolower($n), $q)));
            respond(['ok' => true, 'data' => array_slice($matches, 0, 12)]);
            break;
        }

        case 'predict': {
            $home = trim($_GET['home'] ?? '');
            $away = trim($_GET['away'] ?? '');
            if ($home === '' || $away === '') {
                fail('Both "home" and "away" team names are required.');
            }
            $league = trim($_GET['league'] ?? '');
            $result = Predictor::predictMatch($home, $away, null, $league !== '' ? $league : null);
            respond(['ok' => true, 'data' => $result]);
            break;
        }

        case 'history': {
            $team = trim($_GET['team'] ?? '');
            if ($team === '') {
                fail('"team" is required.');
            }
            $lastN = max(1, min(100, (int) ($_GET['last'] ?? 10)));
            $result = History::teamHistory($team, $lastN);
            respond(['ok' => true, 'data' => $result]);
            break;
        }

        case 'h2h': {
            $teamA = trim($_GET['team_a'] ?? '');
            $teamB = trim($_GET['team_b'] ?? '');
            if ($teamA === '' || $teamB === '') {
                fail('Both "team_a" and "team_b" are required.');
            }
            $lastN = max(1, min(30, (int) ($_GET['last'] ?? 10)));
            $result = History::headToHead($teamA, $teamB, $lastN);
            respond(['ok' => true, 'data' => $result]);
            break;
        }

        case 'fixtures': {
            $league = trim($_GET['league'] ?? '');
            $team = trim($_GET['team'] ?? '');
            $limit = max(1, min(2000, (int) ($_GET['limit'] ?? 1500)));
            $rows = History::upcomingFixtures(
                $league !== '' ? $league : null,
                $team !== '' ? $team : null,
                $limit
            );
            respond(['ok' => true, 'data' => $rows]);
            break;
        }

        case 'backtest': {
            $season = trim($_GET['season'] ?? Backtest::DEFAULT_TEST_SEASON);
            $results = Backtest::run($season);
            $metrics = Backtest::score($results);
            if ($metrics === null) {
                fail("No matches found for season '{$season}'.", 404);
            }
            respond(['ok' => true, 'data' => $metrics]);
            break;
        }

        default:
            fail("Unknown action '{$action}'.", 404);
    }
} catch (InvalidArgumentException $e) {
    // Ambiguous/unresolved team name — this is a normal user-input case, not a server error.
    fail($e->getMessage(), 404);
} catch (RuntimeException $e) {
    fail($e->getMessage(), 404);
} catch (Throwable $e) {
    fail('Internal error: ' . $e->getMessage(), 500);
}
