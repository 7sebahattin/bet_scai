-- NBA: veri kaynağı, maç türü, konferans ve modelin ilk sürümü. Test sonuçları bu sezonun seçimde kullanılmayan maçlarıdır.

ALTER TABLE matches ADD COLUMN stage VARCHAR(20) NULL COMMENT 'NBA: regular veya playoffs';
ALTER TABLE teams ADD COLUMN conference VARCHAR(10) NULL;

UPDATE data_sources SET is_active = 1, name = 'balldontlie' WHERE code = 'balldontlie';

INSERT INTO model_versions (sport_id, name, version, status, description, trained_from, trained_to, created_at)
SELECT id, 'NBA sayı farkı', '1.0', 'active', 'Hücum/savunma puanları ve Elo ortalaması, normal dağılım', '2023-10-24', '2026-06-30', UTC_TIMESTAMP() FROM sports WHERE code = 'basketball';

INSERT INTO model_parameters (model_version_id, param_key, param_value)
SELECT v.id, x.k, x.v FROM model_versions v JOIN sports s ON s.id = v.sport_id AND s.code = 'basketball' JOIN (
    SELECT 'elo_k' AS k, 25 AS v
    UNION ALL SELECT 'elo_home', 50
    UNION ALL SELECT 'elo_carry', 0.75
    UNION ALL SELECT 'elo_per_point', 26
    UNION ALL SELECT 'learn', 0.05
    UNION ALL SELECT 'carry', 0.6
    UNION ALL SELECT 'home_points', 2
    UNION ALL SELECT 'league_learn', 0.003
    UNION ALL SELECT 'tired_home', 2.2
    UNION ALL SELECT 'tired_away', 2.6
    UNION ALL SELECT 'total_spread', 0.85
    UNION ALL SELECT 'weight_elo', 0.5
    UNION ALL SELECT 'sd_margin', 14.4
    UNION ALL SELECT 'sd_total', 18.7
) x WHERE v.version = '1.0';

INSERT INTO model_evaluations (model_version_id, market_id, test_from, test_to, sample_size, brier, log_loss, calibration, created_at)
SELECT v.id, m.id, '2026-10-20', '2026-12-26', 466, x.brier, x.log_loss, x.calibration, UTC_TIMESTAMP()
FROM model_versions v JOIN sports s ON s.id = v.sport_id AND s.code = 'basketball' JOIN markets m ON m.sport_id = s.id JOIN (
    SELECT 'HANDICAP' AS market, 0.22242157 AS brier, 0.63436647 AS log_loss,
        '{"line":0,"error":14.66,"base_error":15.56,"base_brier":0.2524,"base_log_loss":0.698,"bins":[{"from":0,"count":2,"predicted":0.0853,"actual":0},{"from":0.1,"count":53,"predicted":0.1637,"actual":0.1321},{"from":0.2,"count":102,"predicted":0.2586,"actual":0.3137},{"from":0.3,"count":155,"predicted":0.3537,"actual":0.3677},{"from":0.4,"count":154,"predicted":0.4493,"actual":0.4416},{"from":0.5,"count":154,"predicted":0.5507,"actual":0.5584},{"from":0.6,"count":155,"predicted":0.6463,"actual":0.6323},{"from":0.7,"count":102,"predicted":0.7414,"actual":0.6863},{"from":0.8,"count":53,"predicted":0.8363,"actual":0.8679},{"from":0.9,"count":2,"predicted":0.9147,"actual":1}]}' AS calibration
    UNION ALL SELECT 'TOTAL', 0.24463067, 0.68226238,
        '{"error":18.32,"base_error":18.85,"base_brier":0.25,"base_log_loss":0.6931,"bins":[{"from":0.1,"count":2,"predicted":0.182,"actual":0},{"from":0.2,"count":49,"predicted":0.2676,"actual":0.3673},{"from":0.3,"count":148,"predicted":0.3609,"actual":0.3649},{"from":0.4,"count":267,"predicted":0.4513,"actual":0.5131},{"from":0.5,"count":267,"predicted":0.5487,"actual":0.4869},{"from":0.6,"count":148,"predicted":0.6391,"actual":0.6351},{"from":0.7,"count":49,"predicted":0.7324,"actual":0.6327},{"from":0.8,"count":2,"predicted":0.818,"actual":1}]}'
) x ON x.market = m.code WHERE v.version = '1.0';
