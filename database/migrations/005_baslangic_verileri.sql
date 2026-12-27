-- Başlangıç tanımları: sporlar, ligler, marketler, veri kaynakları.
-- Kaynaklar, Faz 2'de anahtarla sınanana kadar kapalıdır.

INSERT INTO sports (code, name) VALUES ('football', 'Futbol'), ('basketball', 'Basketbol');

INSERT INTO leagues (sport_id, code, name, country, is_active)
SELECT s.id, x.code, x.name, x.country, x.is_active FROM sports s JOIN (
    SELECT 'football' AS sport, 'E0' AS code, 'Premier League' AS name, 'İngiltere' AS country, 1 AS is_active
    UNION ALL SELECT 'football', 'SP1', 'La Liga', 'İspanya', 1
    UNION ALL SELECT 'football', 'D1', 'Bundesliga', 'Almanya', 1
    UNION ALL SELECT 'football', 'I1', 'Serie A', 'İtalya', 1
    UNION ALL SELECT 'football', 'F1', 'Ligue 1', 'Fransa', 1
    UNION ALL SELECT 'football', 'T1', 'Süper Lig', 'Türkiye', 1
    UNION ALL SELECT 'basketball', 'NBA', 'NBA', 'ABD', 1
    UNION ALL SELECT 'basketball', 'EUROLEAGUE', 'EuroLeague', 'Avrupa', 0
) x ON x.sport = s.code;

INSERT INTO markets (sport_id, code, name, has_line)
SELECT s.id, x.code, x.name, x.has_line FROM sports s JOIN (
    SELECT 'football' AS sport, '1X2' AS code, 'Maç sonucu' AS name, 0 AS has_line
    UNION ALL SELECT 'football', 'TOTAL', 'Toplam gol', 1
    UNION ALL SELECT 'basketball', 'HANDICAP', 'Sayı handikabı', 1
    UNION ALL SELECT 'basketball', 'TOTAL', 'Toplam sayı', 1
) x ON x.sport = s.code;

INSERT INTO market_selections (market_id, code, name, sort_order)
SELECT m.id, x.code, x.name, x.sort_order FROM markets m JOIN (
    SELECT '1X2' AS market, 'HOME' AS code, 'MS 1' AS name, 1 AS sort_order
    UNION ALL SELECT '1X2', 'DRAW', 'MS X', 2
    UNION ALL SELECT '1X2', 'AWAY', 'MS 2', 3
    UNION ALL SELECT 'TOTAL', 'OVER', 'Üst', 1
    UNION ALL SELECT 'TOTAL', 'UNDER', 'Alt', 2
    UNION ALL SELECT 'HANDICAP', 'HOME', 'Ev sahibi', 1
    UNION ALL SELECT 'HANDICAP', 'AWAY', 'Deplasman', 2
) x ON x.market = m.code;

INSERT INTO bookmakers (code, name, is_manual) VALUES ('manual', 'Elle girilen oran', 1);

INSERT INTO data_sources (code, name, base_url, daily_limit, monthly_limit, per_minute_limit, terms_checked_at, is_active) VALUES
    ('manual', 'Elle giriş', NULL, NULL, NULL, NULL, NULL, 1),
    ('football_data_uk', 'football-data.co.uk', 'https://football-data.co.uk', NULL, NULL, NULL, '2026-12-26', 0),
    ('api_football', 'API-Football', 'https://v3.football.api-sports.io', 100, NULL, NULL, NULL, 0),
    ('odds_api', 'The Odds API', 'https://api.the-odds-api.com', NULL, 500, NULL, '2026-12-26', 0),
    ('balldontlie', 'balldontlie (NBA)', 'https://api.balldontlie.io', NULL, NULL, 5, '2026-12-26', 0);
