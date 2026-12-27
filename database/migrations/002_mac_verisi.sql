-- Maç, istatistik, oran ve API kayıtları.

CREATE TABLE matches (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    season_id BIGINT UNSIGNED NOT NULL,
    home_team_id BIGINT UNSIGNED NOT NULL,
    away_team_id BIGINT UNSIGNED NOT NULL,
    match_date DATE NOT NULL COMMENT 'Maçın yerel günü',
    kickoff_at DATETIME NULL COMMENT 'UTC, saat bilinmiyorsa boş',
    status VARCHAR(20) NOT NULL DEFAULT 'scheduled',
    home_score SMALLINT UNSIGNED NULL,
    away_score SMALLINT UNSIGNED NULL,
    home_score_regular SMALLINT UNSIGNED NULL,
    away_score_regular SMALLINT UNSIGNED NULL,
    finished_at DATETIME NULL,
    data_source_id BIGINT UNSIGNED NOT NULL,
    fetched_at DATETIME NOT NULL,
    UNIQUE KEY uq_matches (season_id, home_team_id, away_team_id, match_date),
    KEY ix_matches_kickoff (kickoff_at, status),
    KEY ix_matches_date (match_date, status),
    KEY ix_matches_home (home_team_id, match_date),
    KEY ix_matches_away (away_team_id, match_date),
    CONSTRAINT fk_matches_season_id FOREIGN KEY (season_id) REFERENCES seasons (id),
    CONSTRAINT fk_matches_home_team_id FOREIGN KEY (home_team_id) REFERENCES teams (id),
    CONSTRAINT fk_matches_away_team_id FOREIGN KEY (away_team_id) REFERENCES teams (id),
    CONSTRAINT fk_matches_data_source_id FOREIGN KEY (data_source_id) REFERENCES data_sources (id),
    CONSTRAINT ck_matches_teams CHECK (home_team_id <> away_team_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE match_statistics (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    match_id BIGINT UNSIGNED NOT NULL,
    team_id BIGINT UNSIGNED NOT NULL,
    stat_code VARCHAR(40) NOT NULL,
    stat_value DECIMAL(12,4) NOT NULL,
    data_source_id BIGINT UNSIGNED NOT NULL,
    fetched_at DATETIME NOT NULL,
    UNIQUE KEY uq_match_statistics (match_id, team_id, stat_code, data_source_id, fetched_at),
    CONSTRAINT fk_match_statistics_match_id FOREIGN KEY (match_id) REFERENCES matches (id),
    CONSTRAINT fk_match_statistics_team_id FOREIGN KEY (team_id) REFERENCES teams (id),
    CONSTRAINT fk_match_statistics_data_source_id FOREIGN KEY (data_source_id) REFERENCES data_sources (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE player_absences (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    player_id BIGINT UNSIGNED NOT NULL,
    match_id BIGINT UNSIGNED NOT NULL,
    reason VARCHAR(120) NULL,
    reported_at DATETIME NOT NULL,
    data_source_id BIGINT UNSIGNED NOT NULL,
    UNIQUE KEY uq_player_absences (player_id, match_id, reported_at, data_source_id),
    CONSTRAINT fk_player_absences_player_id FOREIGN KEY (player_id) REFERENCES players (id),
    CONSTRAINT fk_player_absences_match_id FOREIGN KEY (match_id) REFERENCES matches (id),
    CONSTRAINT fk_player_absences_data_source_id FOREIGN KEY (data_source_id) REFERENCES data_sources (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE odds_snapshots (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    match_id BIGINT UNSIGNED NOT NULL,
    bookmaker_id BIGINT UNSIGNED NOT NULL,
    market_selection_id BIGINT UNSIGNED NOT NULL,
    line_value DECIMAL(6,2) NOT NULL DEFAULT 0 COMMENT 'Çizgisiz marketlerde 0',
    decimal_odds DECIMAL(8,3) NOT NULL,
    snapshot_group CHAR(32) NOT NULL COMMENT 'Aynı şirketin aynı anda verdiği karşılıklı oranlar',
    captured_at DATETIME NOT NULL,
    is_closing TINYINT(1) NOT NULL DEFAULT 0,
    data_source_id BIGINT UNSIGNED NOT NULL,
    UNIQUE KEY uq_odds_snapshots (snapshot_group, market_selection_id, line_value),
    KEY ix_odds_snapshots_match (match_id, captured_at),
    CONSTRAINT fk_odds_snapshots_match_id FOREIGN KEY (match_id) REFERENCES matches (id),
    CONSTRAINT fk_odds_snapshots_bookmaker_id FOREIGN KEY (bookmaker_id) REFERENCES bookmakers (id),
    CONSTRAINT fk_odds_snapshots_market_selection_id FOREIGN KEY (market_selection_id) REFERENCES market_selections (id),
    CONSTRAINT fk_odds_snapshots_data_source_id FOREIGN KEY (data_source_id) REFERENCES data_sources (id),
    CONSTRAINT ck_odds_snapshots_odds CHECK (decimal_odds > 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE api_request_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    data_source_id BIGINT UNSIGNED NOT NULL,
    endpoint VARCHAR(190) NOT NULL,
    params_hash CHAR(64) NOT NULL,
    http_status SMALLINT UNSIGNED NULL,
    duration_ms INT UNSIGNED NULL,
    credits_used INT UNSIGNED NOT NULL DEFAULT 0,
    cache_hit TINYINT(1) NOT NULL DEFAULT 0,
    error_code VARCHAR(60) NULL,
    response_path VARCHAR(190) NULL,
    requested_at DATETIME NOT NULL,
    KEY ix_api_request_logs_source (data_source_id, requested_at),
    KEY ix_api_request_logs_params (params_hash),
    CONSTRAINT fk_api_request_logs_data_source_id FOREIGN KEY (data_source_id) REFERENCES data_sources (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE api_usage_daily (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    data_source_id BIGINT UNSIGNED NOT NULL,
    usage_date DATE NOT NULL,
    request_count INT UNSIGNED NOT NULL DEFAULT 0,
    credits_used INT UNSIGNED NOT NULL DEFAULT 0,
    remaining_reported INT UNSIGNED NULL,
    UNIQUE KEY uq_api_usage_daily (data_source_id, usage_date),
    CONSTRAINT fk_api_usage_daily_data_source_id FOREIGN KEY (data_source_id) REFERENCES data_sources (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
