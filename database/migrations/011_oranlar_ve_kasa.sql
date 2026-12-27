-- Faz 5: ücretsiz oran kaynağı ve karşılaştırma şirketi.

UPDATE data_sources SET is_active = 1 WHERE code = 'odds_api';

INSERT INTO bookmakers (code, name, is_manual) VALUES ('pinnacle', 'Pinnacle', 0);

ALTER TABLE bets ADD KEY ix_bets_match (match_id, status);
