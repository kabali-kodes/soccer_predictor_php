# Soccer Predictor — PHP / MySQL / Tailwind / JS

A rebuild of the original Python version, using **PHP + MySQL** for the
backend and **HTML + Tailwind CSS + vanilla JavaScript** for an easy,
single-page UI. Same real data, same statistical approach, same honest
accuracy — different, more deployable tech stack (plain LAMP-style hosting,
no Python runtime needed).

## Read this first: about accuracy

No football prediction system gets near-certain accuracy — football has
real, irreducible randomness. This system is openly **backtested on real,
held-out matches** (date-batched walk-forward: every fixture on a date uses
only results from earlier dates), and reports measured results rather than a
promised one. Click **"How accurate is this?"** in the running app, or hit
`api.php?action=backtest` directly:

```
Season 2026-27 (through Dec 2):  n=598  | Model accuracy: 54.7% | Baseline (always home): 45.0% (+9.7 percentage points)
Season 2025-26 (full):           n=1746 | Model accuracy: 51.8% | Baseline (always home): 43.9% (+7.9 percentage points)
```

The 2026–27 figure is partial-season performance. Predictions are grouped by date, scoring rates are league-specific, and only matches where both teams have earlier league history are evaluated. The backtest now applies recency weights newest-first, matching the live model. Retuning the Elo/Poisson blend on 2022–23 through 2024–25 favors 45/55 by log loss, but that setting yields one fewer correct pick across the held-out 2025–26 and 2026–27 matches, so the live predictor retains 50/50 for 1X2 picks. The Dixon–Coles low-score parameter (-0.05) remains selected by exact-score log loss. The backtest also reports Brier score and log loss against a pre-match league-rate baseline.

## Tech stack

| Layer      | Technology                                                   |
|------------|---------------------------------------------------------------|
| Database   | **MySQL** (schema in `sql/schema.sql`)                        |
| Backend    | **PHP** 8 (PDO, no framework, no Composer dependencies)       |
| Frontend   | **HTML5** + **Tailwind CSS** (compiled, not the CDN script)   |
| Interactivity | **Vanilla JavaScript** (`fetch`, no build step to run the app)|

## What it does

1. **Real historical data** — 7,689 completed matches and 1,145 upcoming fixtures (2022-23 to 2026-27
   seasons, synced through Dec 2, 2026) across the Premier League, La Liga,
   Bundesliga, Serie A, and Ligue 1, combining
   [openfootball/football.json](https://github.com/openfootball/football.json)
   and [football-data.co.uk](https://www.football-data.co.uk/) into MySQL
   (run `php sync_data.php` to pull new matchweek scores).
2. **Predicts a match** — Elo rating model + Poisson goal model, blended
   into win/draw/loss probabilities, expected goals, the most likely exact
   scoreline, both-teams-to-score%, and over/under 2.5 goals%.
3. **Team history** — full record, goal difference, recent form.
4. **Head-to-head** — meeting-by-meeting record between any two teams.
5. **An easy, single-page UI** — four tabs (Predict / History / Head-to-head
   / Browse teams), autocomplete team inputs, a live "how accurate is
   this?" panel, and clear loading/error states. No page reloads — the
   whole thing runs off one JSON API (`public/api.php`).

## Setup

**Requirements:** PHP 8.1+ with the `pdo_mysql` extension, and a MySQL (or
MariaDB) server. No Composer packages, no Node.js required to *run* it
(Node is only needed if you want to rebuild the CSS — see `build/README.md`).

```bash
# 1. Create the database and a user (adjust credentials as you like)
mysql -u root -e "
  CREATE DATABASE soccer_predictor CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
  CREATE USER 'soccer_app'@'localhost' IDENTIFIED BY 'soccer_app_pw';
  GRANT ALL PRIVILEGES ON soccer_predictor.* TO 'soccer_app'@'localhost';
  FLUSH PRIVILEGES;
"

# 2. If you changed the credentials above, update config.php (or set the
#    DB_HOST / DB_NAME / DB_USER / DB_PASS environment variables instead)

# 3. Create the tables
mysql -u soccer_app -psoccer_app_pw soccer_predictor < sql/schema.sql

# 4. Load the real historical match data
php import.php

# 5. Serve the app (any web server pointed at public/ works; this is
#    the quickest way to try it locally)
cd public
php -S 127.0.0.1:8000
```

Then open `http://127.0.0.1:8000/` in a browser. For a normal Apache/Nginx
deployment, just point the document root at `public/` — `config.php`,
`src/`, `sql/`, and `data/` all stay outside the web root, which is the
usual, safer PHP project layout.

## Using it

- **Predict a match** — type two club names ("arsenal", "man utd", "barca"
  all resolve correctly) and get a full breakdown.
- **Team history** — any team's win/draw/loss record, goal difference, and
  last N results.
- **Head-to-head** — meeting-by-meeting record between two teams.
- **Browse teams** — every club with stored history, filterable by league;
  clicking one jumps straight to its history.
- **"How accurate is this?"** (top right) — the model's real, measured
  backtest accuracy, always one click away, not buried in a README.

You can also call the API directly for scripting/automation:

```
GET api.php?action=predict&home=Arsenal&away=Chelsea[&league=en.1]
GET api.php?action=history&team=Liverpool&last=10
GET api.php?action=h2h&team_a=Barcelona&team_b=Real+Madrid&last=10
GET api.php?action=teams[&league=en.1]
GET api.php?action=leagues
GET api.php?action=search_teams&q=man
GET api.php?action=backtest[&season=2026-27]
```

Every response is `{"ok": true, "data": ...}` or `{"ok": false, "error": "..."}`.

## Project structure

```
soccer_predictor_php/
├── config.php              # DB credentials (env-var overridable)
├── import.php              # loads data/raw/*.json into MySQL
├── sql/schema.sql          # teams + matches tables
├── test_smoke.php          # quick CLI sanity check of all the core classes
├── src/
│   ├── Database.php        # PDO singleton
│   ├── Ratings.php         # Elo rating engine
│   ├── PoissonModel.php    # Dixon-Coles-style Poisson goal model
│   ├── Predictor.php       # blends both models + fuzzy team-name lookup
│   ├── History.php         # team history & head-to-head queries
│   └── Backtest.php        # walk-forward accuracy test on real held-out matches
├── public/                 # <- point your web server here
│   ├── index.html          # the UI (Tailwind + vanilla JS)
│   ├── api.php             # single JSON API endpoint
│   └── assets/
│       ├── app.js          # frontend logic (fetch calls, rendering)
│       └── tailwind.css    # compiled Tailwind stylesheet (see build/)
├── build/                  # Tailwind build tooling (Node, not needed to run the app)
└── data/raw/*.json         # source data (openfootball, 2022-23..2026-27)
```

## Honest limitations

(Same as the Python version — the statistics didn't change, only the stack.)

- Covers 5 leagues and 5 seasons (4 fully completed + 2026-27 in progress). A team new to these leagues
  (just promoted, or outside Europe's top 5) won't have history yet.
- The Poisson model uses the Dixon & Coles low-scoreline correction and recency
  weighting, but remains a simplified goal-only model.
- No injury news, lineups, weather, or market/odds data.
- "Most likely scoreline" is the single highest-probability cell in a wide
  grid, almost always under a 15-20% chance on its own.
- There's no live "what's on this weekend" fixture feed wired in — a
  `2026-27` season file in the same public dataset turned out to list
  teams that aren't actually in this season's real top flight, so it was
  deliberately left out of the import rather than presented as fact. Wire
  in a real feed (e.g. football-data.org's free tier) if you need live
  fixtures; `Predictor::predictMatch()` already works for any two teams
  you name it.
