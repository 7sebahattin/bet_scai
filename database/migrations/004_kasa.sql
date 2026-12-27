-- Kasa ve gerçek bahisler. Model tahminlerinden ayrı tutulur.

CREATE TABLE bankroll (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(80) NOT NULL,
    currency CHAR(3) NOT NULL DEFAULT 'TRY',
    initial_balance DECIMAL(12,2) NOT NULL,
    unit_stake DECIMAL(12,2) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    opened_at DATETIME NOT NULL,
    UNIQUE KEY uq_bankroll_name (user_id, name),
    CONSTRAINT fk_bankroll_user_id FOREIGN KEY (user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE bets (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    bankroll_id BIGINT UNSIGNED NOT NULL,
    prediction_id BIGINT UNSIGNED NULL,
    match_id BIGINT UNSIGNED NOT NULL,
    market_selection_id BIGINT UNSIGNED NOT NULL,
    bookmaker_id BIGINT UNSIGNED NULL,
    line_value DECIMAL(6,2) NOT NULL DEFAULT 0,
    odds DECIMAL(8,3) NOT NULL,
    model_probability DECIMAL(9,8) NULL,
    fair_odds DECIMAL(10,4) NULL,
    model_version_id BIGINT UNSIGNED NULL,
    data_source_id BIGINT UNSIGNED NULL,
    stake DECIMAL(12,2) NOT NULL,
    status ENUM('pending','won','lost','void','half_won','half_lost') NOT NULL DEFAULT 'pending',
    payout DECIMAL(12,2) NULL,
    placed_at DATETIME NOT NULL,
    settled_at DATETIME NULL,
    KEY ix_bets_placed (bankroll_id, placed_at),
    KEY ix_bets_status (status),
    CONSTRAINT fk_bets_bankroll_id FOREIGN KEY (bankroll_id) REFERENCES bankroll (id),
    CONSTRAINT fk_bets_prediction_id FOREIGN KEY (prediction_id) REFERENCES predictions (id),
    CONSTRAINT fk_bets_match_id FOREIGN KEY (match_id) REFERENCES matches (id),
    CONSTRAINT fk_bets_market_selection_id FOREIGN KEY (market_selection_id) REFERENCES market_selections (id),
    CONSTRAINT fk_bets_bookmaker_id FOREIGN KEY (bookmaker_id) REFERENCES bookmakers (id),
    CONSTRAINT fk_bets_model_version_id FOREIGN KEY (model_version_id) REFERENCES model_versions (id),
    CONSTRAINT fk_bets_data_source_id FOREIGN KEY (data_source_id) REFERENCES data_sources (id),
    CONSTRAINT ck_bets_amounts CHECK (odds > 1 AND stake > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE bankroll_transactions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    bankroll_id BIGINT UNSIGNED NOT NULL,
    bet_id BIGINT UNSIGNED NULL,
    type ENUM('opening','deposit','withdrawal','stake','payout','refund','correction') NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    balance_after DECIMAL(12,2) NOT NULL,
    note VARCHAR(190) NULL,
    created_at DATETIME NOT NULL,
    KEY ix_bankroll_transactions_time (bankroll_id, created_at),
    CONSTRAINT fk_bankroll_transactions_bankroll_id FOREIGN KEY (bankroll_id) REFERENCES bankroll (id),
    CONSTRAINT fk_bankroll_transactions_bet_id FOREIGN KEY (bet_id) REFERENCES bets (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
