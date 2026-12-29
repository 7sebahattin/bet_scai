-- OddsPapi: Pinnacle'ın karşılıklı gol oranı, yedek Pinnacle oranı ve biten maçların geçmiş oranları.
INSERT INTO data_sources (code, name, base_url, monthly_limit, is_active) VALUES ('oddspapi', 'OddsPapi', 'https://api.oddspapi.io', 250, 1);

INSERT INTO bookmakers (code, name, is_manual) VALUES ('bet365', 'bet365', 0), ('tipico', 'Tipico', 0), ('betano', 'Betano', 0), ('unibet', 'Unibet', 0);

-- Maçın kaynaktaki karşılığı ve geçmiş oranlarının indirilme durumu
CREATE TABLE odds_archive (
    match_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    external_id VARCHAR(60) NOT NULL,
    starts_at DATETIME NOT NULL COMMENT 'Kaynağın bildirdiği başlama saati, UTC',
    step TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Kaç şirket takımı indirildi',
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Bu adımda art arda başarısız deneme',
    checked_at DATETIME NULL,
    model_version_id BIGINT UNSIGNED NULL COMMENT 'Olasılıkları hesaplayan sürüm',
    model_probabilities VARCHAR(255) NULL COMMENT 'Maç gününden önceki sonuçlarla geriye dönük tahmin, JSON',
    UNIQUE KEY uq_odds_archive_external (external_id),
    KEY ix_odds_archive_step (step, checked_at),
    CONSTRAINT fk_odds_archive_match_id FOREIGN KEY (match_id) REFERENCES matches (id),
    CONSTRAINT fk_odds_archive_model_version_id FOREIGN KEY (model_version_id) REFERENCES model_versions (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bir şirketin bir marketteki oranları üç anda. Oranlar seçenek sırasıyla ve | ile ayrılır: 1X2 için ev|beraberlik|deplasman.
CREATE TABLE odds_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    match_id BIGINT UNSIGNED NOT NULL,
    bookmaker_id BIGINT UNSIGNED NOT NULL,
    market_id BIGINT UNSIGNED NOT NULL,
    line_value DECIMAL(6,2) NOT NULL DEFAULT 0,
    first_odds VARCHAR(40) NULL COMMENT 'Açılış',
    first_at DATETIME NULL,
    day_odds VARCHAR(40) NULL COMMENT 'Maçtan 24 saat önce',
    closing_odds VARCHAR(40) NULL COMMENT 'Maç başlamadan önceki son oran',
    UNIQUE KEY uq_odds_history (match_id, bookmaker_id, market_id, line_value),
    KEY ix_odds_history_market (market_id, match_id),
    CONSTRAINT fk_odds_history_match_id FOREIGN KEY (match_id) REFERENCES matches (id),
    CONSTRAINT fk_odds_history_bookmaker_id FOREIGN KEY (bookmaker_id) REFERENCES bookmakers (id),
    CONSTRAINT fk_odds_history_market_id FOREIGN KEY (market_id) REFERENCES markets (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
