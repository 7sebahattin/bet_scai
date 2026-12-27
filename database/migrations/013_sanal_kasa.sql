-- Sanal Kelly kasası: gerçek para, gerçek kasa ve gerçek bahislerle ilgisi yoktur.
-- En yeni kayıt açık denemedir; yeniden başlatınca eskisi silinmez.

CREATE TABLE paper_accounts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    initial_balance DECIMAL(12,2) NOT NULL,
    is_paused TINYINT(1) NOT NULL DEFAULT 0,
    started_at DATETIME NOT NULL,
    CONSTRAINT ck_paper_accounts_balance CHECK (initial_balance > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE paper_bets (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    paper_account_id BIGINT UNSIGNED NOT NULL,
    match_id BIGINT UNSIGNED NOT NULL,
    market_selection_id BIGINT UNSIGNED NOT NULL,
    odds_snapshot_id BIGINT UNSIGNED NOT NULL,
    model_version_id BIGINT UNSIGNED NOT NULL,
    line_value DECIMAL(6,2) NOT NULL DEFAULT 0,
    odds DECIMAL(8,3) NOT NULL,
    model_probability DECIMAL(9,8) NOT NULL,
    probability DECIMAL(9,8) NOT NULL COMMENT 'Model ile piyasanın ortalaması',
    kelly DECIMAL(9,8) NOT NULL COMMENT 'Tam Kelly oranı',
    stake DECIMAL(12,2) NOT NULL,
    status ENUM('pending','won','lost','void') NOT NULL DEFAULT 'pending',
    payout DECIMAL(12,2) NOT NULL DEFAULT 0,
    placed_at DATETIME NOT NULL,
    settled_at DATETIME NULL,
    UNIQUE KEY uq_paper_bets_match (paper_account_id, match_id),
    KEY ix_paper_bets_status (status),
    CONSTRAINT fk_paper_bets_account FOREIGN KEY (paper_account_id) REFERENCES paper_accounts (id),
    CONSTRAINT fk_paper_bets_match FOREIGN KEY (match_id) REFERENCES matches (id),
    CONSTRAINT fk_paper_bets_selection FOREIGN KEY (market_selection_id) REFERENCES market_selections (id),
    CONSTRAINT fk_paper_bets_snapshot FOREIGN KEY (odds_snapshot_id) REFERENCES odds_snapshots (id),
    CONSTRAINT fk_paper_bets_version FOREIGN KEY (model_version_id) REFERENCES model_versions (id),
    CONSTRAINT ck_paper_bets_amounts CHECK (odds > 1 AND stake > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO paper_accounts (initial_balance, started_at) VALUES (10000, UTC_TIMESTAMP());
