-- Futbol tahmin modelinin ilk sürümü. Sabitler 2024/25 ve 2025/26 ile seçildi, test 2026/27'nin seçimde kullanılmayan maçlarıdır.

INSERT INTO model_versions (sport_id, name, version, status, description, trained_from, trained_to, created_at)
SELECT id, 'Futbol birleşik', '1.0', 'active', 'Dixon-Coles ve Elo ortalaması', '2023-08-01', '2026-06-30', UTC_TIMESTAMP() FROM sports WHERE code = 'football';

INSERT INTO model_parameters (model_version_id, param_key, param_value)
SELECT v.id, x.k, x.v FROM model_versions v JOIN sports s ON s.id = v.sport_id AND s.code = 'football' JOIN (
    SELECT 'half_life' AS k, 420 AS v
    UNION ALL SELECT 'shrink', 8
    UNION ALL SELECT 'new_attack', 0.8
    UNION ALL SELECT 'new_defence', 1.2
    UNION ALL SELECT 'total_spread', 0.6
    UNION ALL SELECT 'elo_k', 20
    UNION ALL SELECT 'elo_home', 60
    UNION ALL SELECT 'elo_new', 100
    UNION ALL SELECT 'elo_slope', 2.1
    UNION ALL SELECT 'elo_win', -0.33
    UNION ALL SELECT 'elo_draw', 0.87
    UNION ALL SELECT 'weight_poisson', 0
    UNION ALL SELECT 'weight_dixon_coles', 0.5
    UNION ALL SELECT 'weight_elo', 0.5
) x WHERE v.version = '1.0';

INSERT INTO model_evaluations (model_version_id, market_id, test_from, test_to, sample_size, brier, log_loss, calibration, created_at)
SELECT v.id, m.id, '2026-08-15', '2026-12-26', x.n, x.brier, x.log_loss, x.calibration, UTC_TIMESTAMP()
FROM model_versions v JOIN sports s ON s.id = v.sport_id AND s.code = 'football' JOIN markets m ON m.sport_id = s.id JOIN (
    SELECT '1X2' AS market, 751 AS n, 0.57832712 AS brier, 0.97459807 AS log_loss,
        '{"base_brier":0.6441,"base_log_loss":1.0651,"bins":[{"from":0,"count":45,"predicted":0.0752,"actual":0.0444},{"from":0.1,"count":282,"predicted":0.1587,"actual":0.1206},{"from":0.2,"count":964,"predicted":0.2567,"actual":0.2604},{"from":0.3,"count":340,"predicted":0.3482,"actual":0.3324},{"from":0.4,"count":267,"predicted":0.448,"actual":0.4532},{"from":0.5,"count":184,"predicted":0.5415,"actual":0.538},{"from":0.6,"count":109,"predicted":0.6449,"actual":0.7248},{"from":0.7,"count":45,"predicted":0.738,"actual":0.8222},{"from":0.8,"count":17,"predicted":0.8382,"actual":0.8824}]}' AS calibration
    UNION ALL SELECT 'TOTAL', 751, 0.47788447, 0.67072605,
        '{"base_brier":0.4905,"base_log_loss":0.6836,"bins":[{"from":0.2,"count":12,"predicted":0.2655,"actual":0.3333},{"from":0.3,"count":142,"predicted":0.367,"actual":0.3028},{"from":0.4,"count":597,"predicted":0.4572,"actual":0.4523},{"from":0.5,"count":597,"predicted":0.5428,"actual":0.5477},{"from":0.6,"count":142,"predicted":0.633,"actual":0.6972},{"from":0.7,"count":12,"predicted":0.7345,"actual":0.6667}]}'
) x ON x.market = m.code WHERE v.version = '1.0';
