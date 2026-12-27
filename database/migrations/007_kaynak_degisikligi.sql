-- football-data.co.uk Türkiye'den erişime kapalı olduğu için kaldırıldı, güncel sonuçlar TheSportsDB'den gelir.
-- Süper Lig kapsamdan çıktı. Kayıtları silinmez, yalnızca kullanılmaz.

ALTER TABLE matches ADD COLUMN round TINYINT UNSIGNED NULL COMMENT 'Lig haftası' AFTER season_id;

UPDATE leagues SET is_active = 0 WHERE code = 'T1';

UPDATE data_sources SET is_active = 0 WHERE code = 'football_data_uk';

INSERT INTO data_sources (code, name, base_url, per_minute_limit, terms_checked_at, is_active) VALUES
    ('thesportsdb', 'TheSportsDB', 'https://www.thesportsdb.com/api/v1/json/123', 30, '2026-12-27', 1);

DELETE FROM data_files;
