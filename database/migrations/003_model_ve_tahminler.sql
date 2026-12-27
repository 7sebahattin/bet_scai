-- Model sürümleri, analizler ve tahminler.

CREATE TABLE model_versions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    sport_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(60) NOT NULL,
    version VARCHAR(20) NOT NULL,
    status ENUM('candidate','active','retired') NOT NULL DEFAULT 'candidate',
    description TEXT NULL,
    trained_from DATE NULL,
    trained_to DATE NULL,
    approved_at DATETIME NULL,
    approved_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    UNIQUE KEY uq_model_versions (sport_id, name, version),
    CONSTRAINT fk_model_versions_sport_id FOREIGN KEY (sport_id) REFERENCES sports (id),
    CONSTRAINT fk_model_versions_approved_by FOREIGN KEY (approved_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE model_parameters (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    model_version_id BIGINT UNSIGNED NOT NULL,
    league_id BIGINT UNSIGNED NULL COMMENT 'Boşsa tüm ligler',
    league_key BIGINT UNSIGNED GENERATED ALWAYS AS (IFNULL(league_id, 0)) STORED,
    param_key VARCHAR(60) NOT NULL,
    param_value DECIMAL(20,10) NOT NULL,
    UNIQUE KEY uq_model_parameters (model_version_id, league_key, param_key),
    CONSTRAINT fk_model_parameters_model_version_id FOREIGN KEY (model_version_id) REFERENCES model_versions (id),
    CONSTRAINT fk_model_parameters_league_id FOREIGN KEY (league_id) REFERENCES leagues (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE model_evaluations (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    model_version_id BIGINT UNSIGNED NOT NULL,
    baseline_version_id BIGINT UNSIGNED NULL,
    league_id BIGINT UNSIGNED NULL,
    market_id BIGINT UNSIGNED NULL,
    test_from DATE NOT NULL,
    test_to DATE NOT NULL,
    sample_size INT UNSIGNED NOT NULL,
    brier DECIMAL(10,8) NULL,
    log_loss DECIMAL(12,8) NULL,
    roi DECIMAL(10,6) NULL,
    p_value DECIMAL(10,8) NULL,
    calibration JSON NULL,
    created_at DATETIME NOT NULL,
    CONSTRAINT fk_model_evaluations_model_version_id FOREIGN KEY (model_version_id) REFERENCES model_versions (id),
    CONSTRAINT fk_model_evaluations_baseline_version_id FOREIGN KEY (baseline_version_id) REFERENCES model_versions (id),
    CONSTRAINT fk_model_evaluations_league_id FOREIGN KEY (league_id) REFERENCES leagues (id),
    CONSTRAINT fk_model_evaluations_market_id FOREIGN KEY (market_id) REFERENCES markets (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE team_form_snapshots (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    team_id BIGINT UNSIGNED NOT NULL,
    match_id BIGINT UNSIGNED NOT NULL,
    cutoff_at DATETIME NOT NULL,
    window_size SMALLINT UNSIGNED NOT NULL,
    venue_scope ENUM('all','home','away') NOT NULL DEFAULT 'all',
    features JSON NOT NULL,
    feature_version VARCHAR(20) NOT NULL,
    created_at DATETIME NOT NULL,
    UNIQUE KEY uq_team_form_snapshots (team_id, match_id, cutoff_at, window_size, venue_scope, feature_version),
    CONSTRAINT fk_team_form_snapshots_team_id FOREIGN KEY (team_id) REFERENCES teams (id),
    CONSTRAINT fk_team_form_snapshots_match_id FOREIGN KEY (match_id) REFERENCES matches (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE team_ratings (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    team_id BIGINT UNSIGNED NOT NULL,
    model_version_id BIGINT UNSIGNED NOT NULL,
    after_match_id BIGINT UNSIGNED NOT NULL,
    rating_type VARCHAR(30) NOT NULL,
    rating DECIMAL(12,5) NOT NULL,
    valid_from DATETIME NOT NULL,
    UNIQUE KEY uq_team_ratings (team_id, rating_type, after_match_id, model_version_id),
    KEY ix_team_ratings_lookup (team_id, rating_type, valid_from),
    CONSTRAINT fk_team_ratings_team_id FOREIGN KEY (team_id) REFERENCES teams (id),
    CONSTRAINT fk_team_ratings_model_version_id FOREIGN KEY (model_version_id) REFERENCES model_versions (id),
    CONSTRAINT fk_team_ratings_after_match_id FOREIGN KEY (after_match_id) REFERENCES matches (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE analysis_sessions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    sport_id BIGINT UNSIGNED NOT NULL,
    target_date DATE NOT NULL,
    filters JSON NULL,
    status ENUM('running','completed','failed') NOT NULL DEFAULT 'running',
    match_count INT UNSIGNED NOT NULL DEFAULT 0,
    started_at DATETIME NOT NULL,
    finished_at DATETIME NULL,
    KEY ix_analysis_sessions_started (started_at),
    CONSTRAINT fk_analysis_sessions_user_id FOREIGN KEY (user_id) REFERENCES users (id),
    CONSTRAINT fk_analysis_sessions_sport_id FOREIGN KEY (sport_id) REFERENCES sports (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE predictions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    analysis_session_id BIGINT UNSIGNED NOT NULL,
    match_id BIGINT UNSIGNED NOT NULL,
    model_version_id BIGINT UNSIGNED NOT NULL,
    market_selection_id BIGINT UNSIGNED NOT NULL,
    line_value DECIMAL(6,2) NOT NULL DEFAULT 0,
    probability DECIMAL(9,8) NOT NULL,
    push_probability DECIMAL(9,8) NOT NULL DEFAULT 0,
    fair_odds DECIMAL(10,4) NULL,
    odds_snapshot_id BIGINT UNSIGNED NULL,
    offered_odds DECIMAL(8,3) NULL,
    implied_probability DECIMAL(9,8) NULL,
    fair_market_probability DECIMAL(9,8) NULL,
    bookmaker_margin DECIMAL(9,8) NULL,
    expected_value DECIMAL(10,6) NULL,
    confidence ENUM('low','medium','high') NOT NULL DEFAULT 'low',
    passed_filters TINYINT(1) NOT NULL DEFAULT 0,
    explanation JSON NULL,
    data_cutoff_at DATETIME NOT NULL,
    created_at DATETIME NOT NULL,
    UNIQUE KEY uq_predictions (analysis_session_id, match_id, model_version_id, market_selection_id, line_value),
    KEY ix_predictions_created (created_at),
    CONSTRAINT fk_predictions_analysis_session_id FOREIGN KEY (analysis_session_id) REFERENCES analysis_sessions (id),
    CONSTRAINT fk_predictions_match_id FOREIGN KEY (match_id) REFERENCES matches (id),
    CONSTRAINT fk_predictions_model_version_id FOREIGN KEY (model_version_id) REFERENCES model_versions (id),
    CONSTRAINT fk_predictions_market_selection_id FOREIGN KEY (market_selection_id) REFERENCES market_selections (id),
    CONSTRAINT fk_predictions_odds_snapshot_id FOREIGN KEY (odds_snapshot_id) REFERENCES odds_snapshots (id),
    CONSTRAINT ck_predictions_probability CHECK (probability >= 0 AND push_probability >= 0 AND probability + push_probability <= 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE prediction_features (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    prediction_id BIGINT UNSIGNED NOT NULL,
    features JSON NOT NULL,
    feature_version VARCHAR(20) NOT NULL,
    source_summary JSON NULL,
    UNIQUE KEY uq_prediction_features (prediction_id),
    CONSTRAINT fk_prediction_features_prediction_id FOREIGN KEY (prediction_id) REFERENCES predictions (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE prediction_results (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    prediction_id BIGINT UNSIGNED NOT NULL,
    outcome ENUM('won','lost','void','half_won','half_lost') NOT NULL,
    actual_total DECIMAL(6,1) NULL,
    brier DECIMAL(10,8) NULL,
    log_loss DECIMAL(12,8) NULL,
    market_brier DECIMAL(10,8) NULL,
    market_log_loss DECIMAL(12,8) NULL,
    closing_odds DECIMAL(8,3) NULL,
    settled_at DATETIME NOT NULL,
    UNIQUE KEY uq_prediction_results (prediction_id),
    CONSTRAINT fk_prediction_results_prediction_id FOREIGN KEY (prediction_id) REFERENCES predictions (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
