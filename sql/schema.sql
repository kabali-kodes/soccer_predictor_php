-- Soccer History & Prediction System — MySQL schema
CREATE TABLE IF NOT EXISTS teams (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL UNIQUE,
    norm_name VARCHAR(100) NOT NULL,
    INDEX idx_norm_name (norm_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS matches (
    id INT AUTO_INCREMENT PRIMARY KEY,
    season VARCHAR(10) NOT NULL,
    league_code VARCHAR(10) NOT NULL,
    league_name VARCHAR(60) NOT NULL,
    match_date DATE NOT NULL,
    home_team_id INT NOT NULL,
    away_team_id INT NOT NULL,
    home_goals TINYINT UNSIGNED NOT NULL,
    away_goals TINYINT UNSIGNED NOT NULL,
    FOREIGN KEY (home_team_id) REFERENCES teams(id),
    FOREIGN KEY (away_team_id) REFERENCES teams(id),
    INDEX idx_match_date (match_date),
    INDEX idx_home_team (home_team_id),
    INDEX idx_away_team (away_team_id),
    INDEX idx_league (league_code),
    INDEX idx_season (season)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS fixtures (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
