-- Faz 2: futbol veri motoru.

ALTER TABLE matches
    ADD COLUMN date_confirmed TINYINT(1) NOT NULL DEFAULT 1 COMMENT '0: sezon programındaki yaklaşık tarih' AFTER kickoff_at,
    ADD COLUMN source_hash CHAR(32) NULL COMMENT 'Değişmeyen satırı yeniden işlememek için' AFTER fetched_at;

ALTER TABLE match_statistics
    ADD UNIQUE KEY uq_match_statistics_code (match_id, team_id, stat_code, data_source_id),
    DROP INDEX uq_match_statistics;

ALTER TABLE odds_snapshots
    ADD COLUMN captured_estimated TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1: kaynak kesin saati vermiyor' AFTER captured_at;

CREATE TABLE data_files (
    file_key VARCHAR(40) NOT NULL PRIMARY KEY,
    data_source_id BIGINT UNSIGNED NOT NULL,
    downloaded_at DATETIME NULL,
    imported_at DATETIME NULL,
    failed_at DATETIME NULL,
    message VARCHAR(255) NOT NULL DEFAULT '',
    CONSTRAINT fk_data_files_data_source_id FOREIGN KEY (data_source_id) REFERENCES data_sources (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE unmatched_teams (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    data_source_id BIGINT UNSIGNED NOT NULL,
    league_id BIGINT UNSIGNED NOT NULL,
    external_name VARCHAR(120) NOT NULL,
    seen_at DATETIME NOT NULL,
    UNIQUE KEY uq_unmatched_teams (data_source_id, league_id, external_name),
    CONSTRAINT fk_unmatched_teams_data_source_id FOREIGN KEY (data_source_id) REFERENCES data_sources (id),
    CONSTRAINT fk_unmatched_teams_league_id FOREIGN KEY (league_id) REFERENCES leagues (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO bookmakers (code, name, is_manual) VALUES ('B365', 'Bet365', 0), ('AVG', 'Piyasa ortalaması', 0);

INSERT INTO data_sources (code, name, base_url, terms_checked_at, is_active) VALUES
    ('openfootball', 'openfootball', 'https://raw.githubusercontent.com/openfootball', '2026-12-27', 1);

UPDATE data_sources SET is_active = 1 WHERE code = 'football_data_uk';
