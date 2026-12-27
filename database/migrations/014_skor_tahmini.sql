-- Skor tahminleri. Eski tahmin değiştirilmez, değişen tahmin yeni kayıt olur; her maçta son kayıt geçerlidir.

CREATE TABLE score_predictions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    analysis_session_id BIGINT UNSIGNED NOT NULL,
    match_id BIGINT UNSIGNED NOT NULL,
    model_version_id BIGINT UNSIGNED NOT NULL,
    home_score SMALLINT UNSIGNED NOT NULL,
    away_score SMALLINT UNSIGNED NOT NULL,
    probability DECIMAL(9,8) NOT NULL COMMENT 'Futbolda skorun tam tutması, basketbolda iki takımın da 5 sayı yakınında kalması',
    expected_home DECIMAL(7,3) NOT NULL,
    expected_away DECIMAL(7,3) NOT NULL,
    scores JSON NULL COMMENT 'Futbol: en olası skorlar ve olasılıkları',
    created_at DATETIME NOT NULL,
    UNIQUE KEY uq_score_predictions (match_id, analysis_session_id),
    CONSTRAINT fk_score_predictions_session FOREIGN KEY (analysis_session_id) REFERENCES analysis_sessions (id),
    CONSTRAINT fk_score_predictions_match FOREIGN KEY (match_id) REFERENCES matches (id),
    CONSTRAINT fk_score_predictions_version FOREIGN KEY (model_version_id) REFERENCES model_versions (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
