-- İki ayrı sanal kasa: iddaa oranıyla ve yabancı sitelerin ortalamasıyla oynayan.
-- Her kaynağın en yeni kaydı açık denemedir.

ALTER TABLE paper_accounts ADD COLUMN source ENUM('iddaa','piyasa') NOT NULL DEFAULT 'iddaa' AFTER id;

-- Eskiden piyasa ortalamasıyla oynanan denemeler
UPDATE paper_accounts SET source = 'piyasa' WHERE id IN (SELECT b.paper_account_id FROM paper_bets b JOIN odds_snapshots o ON o.id = b.odds_snapshot_id JOIN bookmakers k ON k.id = o.bookmaker_id WHERE k.code = 'AVG');

INSERT INTO paper_accounts (source, initial_balance, started_at) SELECT 'iddaa', 10000, UTC_TIMESTAMP() FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM paper_accounts x WHERE x.source = 'iddaa');

INSERT INTO paper_accounts (source, initial_balance, started_at) VALUES ('piyasa', 10000, UTC_TIMESTAMP());
