<?php
/**
 * Syncs recent completed match results from football-data.co.uk CSV feeds
 * into data/raw/*.json and (by default) re-runs import.php to refresh MySQL.
 *
 * Why this exists:
 *   openfootball/football.json sometimes lags on late-season fixtures,
 *   encodes 0-0 draws as flat [0, 0] arrays, or pauses mid-season (e.g. after
 *   September 2026). football-data.co.uk publishes verified final scores and
 *   actual match dates continuously after every matchweek.
 *
 * Run:
 *   php sync_data.php              (downloads latest CSVs, updates JSONs, imports to MySQL)
 *   php sync_data.php --no-import  (updates data/raw/*.json only)
 */
declare(strict_types=1);

const FD_LEAGUES = [
    'E0'  => 'en.1',
    'SP1' => 'es.1',
    'D1'  => 'de.1',
    'I1'  => 'it.1',
    'F1'  => 'fr.1',
];

const FD_SEASONS = [
    '2425' => '2024-25',
    '2526' => '2025-26',
    '2627' => '2026-27',
];

const TEAM_ALIASES = [
    'Wolves'       => 'Wolverhampton Wanderers FC',
    'Ath Bilbao'   => 'Athletic Club',
    'Ath Madrid'   => 'Club Atlético de Madrid',
    'Barcelona'    => 'FC Barcelona',
    'Espanol'      => 'RCD Espanyol de Barcelona',
    'Bayern Munich'=> 'FC Bayern München',
    'Milan'        => 'AC Milan',
    'Paris FC'     => 'Paris FC',
    'Paris SG'     => 'Paris Saint-Germain FC',
    'Rennes'       => 'Stade Rennais FC 1901',
    'St Etienne'   => 'AS Saint-Étienne',
];

function foldAscii(string $s): string
{
    static $accents = [
        'Á'=>'A','À'=>'A','Â'=>'A','Ä'=>'A','Ã'=>'A','Å'=>'A',
        'á'=>'a','à'=>'a','â'=>'a','ä'=>'a','ã'=>'a','å'=>'a',
        'É'=>'E','È'=>'E','Ê'=>'E','Ë'=>'E',
        'é'=>'e','è'=>'e','ê'=>'e','ë'=>'e',
        'Í'=>'I','Ì'=>'I','Î'=>'I','Ï'=>'I',
        'í'=>'i','ì'=>'i','î'=>'i','ï'=>'i',
        'Ó'=>'O','Ò'=>'O','Ô'=>'O','Ö'=>'O','Õ'=>'O','Ø'=>'O',
        'ó'=>'o','ò'=>'o','ô'=>'o','ö'=>'o','õ'=>'o','ø'=>'o',
        'Ú'=>'U','Ù'=>'U','Û'=>'U','Ü'=>'U',
        'ú'=>'u','ù'=>'u','û'=>'u','ü'=>'u',
        'Ñ'=>'N','ñ'=>'n','Ç'=>'C','ç'=>'c','ß'=>'ss',
        'Ý'=>'Y','ý'=>'y','ÿ'=>'y','Č'=>'C','č'=>'c','Š'=>'S','š'=>'s','Ž'=>'Z','ž'=>'z',
    ];
    $folded = strtr($s, $accents);
    $lower = strtolower($folded);
    $clean = preg_replace('/[^a-z0-9]+/', ' ', $lower);
    return trim($clean ?? '');
}

function resolveCanonicalTeam(string $csvName, array $jsonTeams): string
{
    if (isset(TEAM_ALIASES[$csvName]) && in_array(TEAM_ALIASES[$csvName], $jsonTeams, true)) {
        return TEAM_ALIASES[$csvName];
    }
    if (in_array($csvName, $jsonTeams, true)) {
        return $csvName;
    }

    $nc = foldAscii($csvName);
    $words = array_values(array_filter(explode(' ', $nc)));
    $hits = [];
    foreach ($jsonTeams as $jt) {
        $nj = foldAscii($jt);
        if (str_contains($nj, $nc)) {
            $hits[] = $jt;
            continue;
        }
        $allWordsMatch = true;
        foreach ($words as $w) {
            if (!str_contains($nj, $w)) {
                $allWordsMatch = false;
                break;
            }
        }
        if ($allWordsMatch && $words !== []) {
            $hits[] = $jt;
        }
    }

    if (count($hits) === 1) {
        return $hits[0];
    }

    throw new RuntimeException(
        "Could not uniquely map CSV team '{$csvName}' (candidates: " . implode(', ', $hits) . ')'
    );
}

function fetchCsv(string $url): string
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT        => 25,
            CURLOPT_USERAGENT      => 'soccer-predictor-php-sync/1.0',
        ]);
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($body === false || $code < 200 || $code >= 300) {
            throw new RuntimeException("HTTP {$code} fetching {$url}: {$err}");
        }
        return (string) $body;
    }

    $ctx = stream_context_create([
        'http' => [
            'timeout'    => 25,
            'user_agent' => 'soccer-predictor-php-sync/1.0',
        ],
    ]);
    $body = @file_get_contents($url, false, $ctx);
    if ($body === false) {
        throw new RuntimeException("Failed fetching {$url}");
    }
    return $body;
}

function parseCsvDate(string $raw): string
{
    $raw = trim($raw);
    $parts = explode('/', $raw);
    if (count($parts) !== 3) {
        throw new RuntimeException("Unexpected CSV date format: '{$raw}'");
    }
    $fmt = strlen($parts[2]) === 4 ? 'd/m/Y' : 'd/m/y';
    $dt = DateTimeImmutable::createFromFormat($fmt, $raw);
    if ($dt === false) {
        throw new RuntimeException("Invalid CSV date: '{$raw}'");
    }
    return $dt->format('Y-m-d');
}

$totalUpdated = 0;
$totalNormalized = 0;

foreach (FD_SEASONS as $yrCode => $season) {
    foreach (FD_LEAGUES as $fdCode => $leagueCode) {
        $jsonPath = __DIR__ . "/data/raw/{$season}_{$leagueCode}.json";
        if (!file_exists($jsonPath)) {
            echo "Skipping {$season}_{$leagueCode}.json (file not found)\n";
            continue;
        }

        $jdata = json_decode((string) file_get_contents($jsonPath), true);
        if (!is_array($jdata) || !isset($jdata['matches']) || !is_array($jdata['matches'])) {
            throw new RuntimeException("Invalid JSON structure in {$jsonPath}");
        }

        $jsonTeams = [];
        $pairToIdx = [];
        foreach ($jdata['matches'] as $idx => $m) {
            $jsonTeams[$m['team1']] = true;
            $jsonTeams[$m['team2']] = true;
            $pairToIdx[$m['team1'] . '|||' . $m['team2']] = $idx;
        }
        $teamList = array_keys($jsonTeams);
        sort($teamList);

        $url = "https://football-data.co.uk/mmz4281/{$yrCode}/{$fdCode}.csv";
        echo "Fetching {$season} {$leagueCode} ({$url})... ";
        $csvText = fetchCsv($url);

        // Strip UTF-8 BOM if present
        $csvText = preg_replace('/^\xEF\xBB\xBF/', '', $csvText);
        $lines = preg_split("/\r\n|\n|\r/", trim((string) $csvText));
        if (!$lines || count($lines) < 2) {
            echo "empty CSV\n";
            continue;
        }

        $headers = str_getcsv((string) array_shift($lines));
        $colIdx = array_flip($headers);
        foreach (['Date', 'HomeTeam', 'AwayTeam', 'FTHG', 'FTAG'] as $req) {
            if (!isset($colIdx[$req])) {
                throw new RuntimeException("Missing CSV column '{$req}' in {$url}");
            }
        }

        $fileAdded = 0;
        $fileNormalized = 0;

        foreach ($lines as $line) {
            if (trim($line) === '') {
                continue;
            }
            $row = str_getcsv($line);
            $rawHome = trim((string) ($row[$colIdx['HomeTeam']] ?? ''));
            $rawAway = trim((string) ($row[$colIdx['AwayTeam']] ?? ''));
            $rawHg = trim((string) ($row[$colIdx['FTHG']] ?? ''));
            $rawAg = trim((string) ($row[$colIdx['FTAG']] ?? ''));
            $rawDate = trim((string) ($row[$colIdx['Date']] ?? ''));

            if ($rawHome === '' || $rawAway === '' || $rawHg === '' || $rawAg === '' || $rawDate === '') {
                continue;
            }

            $home = resolveCanonicalTeam($rawHome, $teamList);
            $away = resolveCanonicalTeam($rawAway, $teamList);
            $hg = (int) $rawHg;
            $ag = (int) $rawAg;
            $isoDate = parseCsvDate($rawDate);

            $htHg = isset($colIdx['HTHG']) && trim((string) ($row[$colIdx['HTHG']] ?? '')) !== ''
                ? (int) $row[$colIdx['HTHG']] : null;
            $htAg = isset($colIdx['HTAG']) && trim((string) ($row[$colIdx['HTAG']] ?? '')) !== ''
                ? (int) $row[$colIdx['HTAG']] : null;

            $newScore = ['ft' => [$hg, $ag]];
            if ($htHg !== null && $htAg !== null) {
                $newScore['ht'] = [$htHg, $htAg];
            }

            $key = $home . '|||' . $away;
            if (isset($pairToIdx[$key])) {
                $idx = $pairToIdx[$key];
                $existingScore = $jdata['matches'][$idx]['score'] ?? null;
                $hasCanonicalFt = is_array($existingScore)
                    && isset($existingScore['ft'])
                    && is_array($existingScore['ft'])
                    && count($existingScore['ft']) === 2;

                if (!$hasCanonicalFt) {
                    $wasListScore = is_array($existingScore) && array_is_list($existingScore) && count($existingScore) === 2;
                    $jdata['matches'][$idx]['date'] = $isoDate;
                    if (isset($colIdx['Time']) && trim((string) ($row[$colIdx['Time']] ?? '')) !== '') {
                        $jdata['matches'][$idx]['time'] = trim((string) $row[$colIdx['Time']]);
                    }
                    $jdata['matches'][$idx]['score'] = $newScore;
                    if ($wasListScore) {
                        $fileNormalized++;
                    } else {
                        $fileAdded++;
                    }
                }
            } else {
                // Append any newly scheduled/replayed match not in initial JSON
                $entry = [
                    'round' => 'Synced',
                    'date'  => $isoDate,
                    'team1' => $home,
                    'team2' => $away,
                    'score' => $newScore,
                ];
                if (isset($colIdx['Time']) && trim((string) ($row[$colIdx['Time']] ?? '')) !== '') {
                    $entry['time'] = trim((string) $row[$colIdx['Time']]);
                }
                $jdata['matches'][] = $entry;
                $pairToIdx[$key] = count($jdata['matches']) - 1;
                $fileAdded++;
            }
        }

        if ($fileAdded > 0 || $fileNormalized > 0) {
            file_put_contents(
                $jsonPath,
                json_encode($jdata, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n"
            );
        }

        $totalUpdated += $fileAdded;
        $totalNormalized += $fileNormalized;
        echo "ok (+{$fileAdded} new scores, {$fileNormalized} normalized [0,0])\n";
    }
}

echo "\nSync complete: +{$totalUpdated} newly played scores added, {$totalNormalized} list-format scores normalized.\n";

// Also sync near-term upcoming fixture kickoff dates/times from football-data.co.uk/fixtures.csv
echo "Fetching upcoming fixture schedules (fixtures.csv)... ";
try {
    $fixCsv = fetchCsv('https://football-data.co.uk/fixtures.csv');
    $fixCsv = preg_replace('/^\xEF\xBB\xBF/', '', $fixCsv);
    $fixLines = preg_split("/\r\n|\n|\r/", trim((string) $fixCsv));
    $fixUpdated = 0;

    if ($fixLines && count($fixLines) >= 2) {
        $fHeaders = str_getcsv((string) array_shift($fixLines));
        $fCol = array_flip($fHeaders);
        if (isset($fCol['Div'], $fCol['Date'], $fCol['HomeTeam'], $fCol['AwayTeam'])) {
            $byLeague = [];
            foreach ($fixLines as $fl) {
                if (trim($fl) === '') {
                    continue;
                }
                $frow = str_getcsv($fl);
                $div = trim((string) ($frow[$fCol['Div']] ?? ''));
                if (!isset(FD_LEAGUES[$div])) {
                    continue;
                }
                $byLeague[FD_LEAGUES[$div]][] = $frow;
            }

            foreach ($byLeague as $leagueCode => $frows) {
                $jsonPath = __DIR__ . "/data/raw/2026-27_{$leagueCode}.json";
                if (!file_exists($jsonPath)) {
                    continue;
                }
                $jdata = json_decode((string) file_get_contents($jsonPath), true);
                if (!is_array($jdata) || !isset($jdata['matches'])) {
                    continue;
                }
                $jsonTeams = [];
                $pairToIdx = [];
                foreach ($jdata['matches'] as $idx => $m) {
                    $jsonTeams[$m['team1']] = true;
                    $jsonTeams[$m['team2']] = true;
                    $pairToIdx[$m['team1'] . '|||' . $m['team2']] = $idx;
                }
                $teamList = array_keys($jsonTeams);
                sort($teamList);

                $changed = false;
                foreach ($frows as $frow) {
                    $rawH = trim((string) ($frow[$fCol['HomeTeam']] ?? ''));
                    $rawA = trim((string) ($frow[$fCol['AwayTeam']] ?? ''));
                    $rawD = trim((string) ($frow[$fCol['Date']] ?? ''));
                    if ($rawH === '' || $rawA === '' || $rawD === '') {
                        continue;
                    }
                    $home = resolveCanonicalTeam($rawH, $teamList);
                    $away = resolveCanonicalTeam($rawA, $teamList);
                    $isoDate = parseCsvDate($rawD);
                    $rawT = isset($fCol['Time']) ? trim((string) ($frow[$fCol['Time']] ?? '')) : '';
                    $key = $home . '|||' . $away;

                    if (isset($pairToIdx[$key])) {
                        $idx = $pairToIdx[$key];
                        $exScore = $jdata['matches'][$idx]['score'] ?? null;
                        $hasFt = is_array($exScore) && isset($exScore['ft']);
                        if (!$hasFt) {
                            if (($jdata['matches'][$idx]['date'] ?? '') !== $isoDate) {
                                $jdata['matches'][$idx]['date'] = $isoDate;
                                $changed = true;
                                $fixUpdated++;
                            }
                            if ($rawT !== '' && ($jdata['matches'][$idx]['time'] ?? '') !== $rawT) {
                                $jdata['matches'][$idx]['time'] = $rawT;
                                $changed = true;
                            }
                        }
                    }
                }
                if ($changed) {
                    file_put_contents(
                        $jsonPath,
                        json_encode($jdata, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n"
                    );
                }
            }
        }
    }
    echo "ok ({$fixUpdated} fixture dates updated)\n";
} catch (Throwable $e) {
    echo "skipped (" . $e->getMessage() . ")\n";
}

if (!in_array('--no-import', $argv ?? [], true)) {
    echo "\nRunning import.php to refresh MySQL...\n";
    require __DIR__ . '/import.php';
}
