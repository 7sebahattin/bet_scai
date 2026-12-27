-- Faz 6: tahminlerin maç öncesi son piyasa olasılığı ve model arama kayıtları.

ALTER TABLE prediction_results ADD COLUMN closing_probability DECIMAL(9,8) NULL COMMENT 'Maç öncesi son oranların marjsız olasılığı' AFTER closing_odds;

CREATE TABLE model_searches (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    sport_id BIGINT UNSIGNED NOT NULL,
    baseline_version_id BIGINT UNSIGNED NOT NULL,
    candidate_version_id BIGINT UNSIGNED NULL,
    status ENUM('running','done','cancelled') NOT NULL DEFAULT 'running',
    train_from DATE NOT NULL,
    test_from DATE NOT NULL,
    test_to DATE NOT NULL,
    state LONGTEXT NOT NULL COMMENT 'Kaldığı yer, JSON',
    message VARCHAR(500) NULL,
    created_at DATETIME NOT NULL,
    finished_at DATETIME NULL,
    KEY ix_model_searches_status (status),
    CONSTRAINT fk_model_searches_sport_id FOREIGN KEY (sport_id) REFERENCES sports (id),
    CONSTRAINT fk_model_searches_baseline_version_id FOREIGN KEY (baseline_version_id) REFERENCES model_versions (id),
    CONSTRAINT fk_model_searches_candidate_version_id FOREIGN KEY (candidate_version_id) REFERENCES model_versions (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- NBA'nin ilk sınavı Brier değerini tek seçenekle yazmıştı; futbolla aynı tanıma (bütün seçeneklerin toplamı) çevrilir.
UPDATE model_evaluations e JOIN model_versions v ON v.id = e.model_version_id JOIN sports s ON s.id = v.sport_id AND s.code = 'basketball'
SET e.brier = 2 * e.brier, e.calibration = JSON_SET(e.calibration, '$.base_brier', ROUND(2 * JSON_VALUE(e.calibration, '$.base_brier'), 4));
