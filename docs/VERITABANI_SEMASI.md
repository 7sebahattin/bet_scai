# Veritabanı şeması

Tabloların kesin hali `database/migrations` içindeki SQL dosyalarıdır. Bu belge genel bakış ve kuralları anlatır.

## Ortak kurallar

- InnoDB, `utf8mb4_unicode_ci`. Birincil anahtar: `id BIGINT UNSIGNED AUTO_INCREMENT`.
- Zamanlar `DATETIME`, UTC. Oran `DECIMAL(8,3)`, olasılık `DECIMAL(9,8)`, para `DECIMAL(12,2)`, çizgi `DECIMAL(6,2)`.
- Tahmin, oran ve kasa hareketi kayıtları değiştirilmez, yenisi eklenir.
- Geçmişi olan kayıtlarda silme `RESTRICT`.

## Tanımlar

| Tablo | Önemli sütunlar | Benzersiz / indeks |
|---|---|---|
| `users` | username, password_hash, last_login_at | username |
| `login_attempts` * | ip_hash, attempted_at, success | ix (ip_hash, attempted_at) |
| `app_settings` | setting_key, setting_value | setting_key |
| `schema_migrations` * | version, checksum, applied_at | version |
| `sports` * | code, name | code |
| `leagues` | sport_id, code, name, country, is_active | (sport_id, code) |
| `seasons` * | league_id, label, starts_on, ends_on | (league_id, label) |
| `teams` | sport_id, name, normalized_name, country | (sport_id, country, normalized_name) |
| `players` | team_id, name, position, is_active | ix team_id |
| `data_sources` | code, name, base_url, daily_limit, monthly_limit, terms_checked_at, is_active | code |
| `external_ids` * | data_source_id, entity_type, entity_id, external_id | (data_source_id, entity_type, external_id) |
| `markets` * | sport_id, code, name, has_line | (sport_id, code) |
| `market_selections` * | market_id, code, name | (market_id, code) |
| `bookmakers` * | code, name, is_manual | code |

\* İstenen listeye eklenen tablolar. `external_ids`, aynı takım veya maçı farklı kaynaklarda eşleştirir. `markets` ve `market_selections` ile yeni market eklemek tablo değişikliği gerektirmez.

## Maç verisi

| Tablo | Önemli sütunlar | Benzersiz / indeks |
|---|---|---|
| `matches` | season_id, home_team_id, away_team_id, match_date (yerel gün), kickoff_at, status, home_score, away_score, home_score_regular, away_score_regular, finished_at, data_source_id, fetched_at | (season_id, home_team_id, away_team_id, match_date), ix (kickoff_at, status) |
| `match_statistics` | match_id, team_id, stat_code, stat_value, data_source_id, fetched_at | (match_id, team_id, stat_code, data_source_id, fetched_at) |
| `team_form_snapshots` | team_id, match_id, cutoff_at, window_size, venue_scope, features (JSON), feature_version | (team_id, match_id, cutoff_at, window_size, venue_scope, feature_version) |
| `team_ratings` * | team_id, rating_type, rating, after_match_id, valid_from, model_version_id | (team_id, rating_type, after_match_id, model_version_id) |
| `player_absences` * | player_id, match_id, reason, reported_at, data_source_id | (player_id, match_id, reported_at, data_source_id) |
| `odds_snapshots` | match_id, bookmaker_id, market_selection_id, line_value, decimal_odds, snapshot_group, captured_at, data_source_id, is_closing | (snapshot_group, market_selection_id, line_value), ix (match_id, captured_at) |
| `odds_archive` | match_id, external_id, starts_at, step, attempts, checked_at, model_version_id, model_probabilities | match_id, external_id, ix (step, checked_at) |
| `odds_history` | match_id, bookmaker_id, market_id, line_value, first_odds, first_at, day_odds, closing_odds | (match_id, bookmaker_id, market_id, line_value) |

- Ertelenen maç: `external_ids` ile bulunur ve tarihi güncellenir, ikinci kayıt açılmaz.
- `snapshot_group`: aynı şirketin aynı anda verdiği karşılıklı oranlar. Marj yalnızca bu grup içinde hesaplanır.
- `line_value` boş bırakılmaz, çizgisiz marketlerde `0` yazılır. MySQL boş değerleri benzersizlikte ayrı saydığı için gerekli.

## API kullanımı

| Tablo | Önemli sütunlar | Benzersiz / indeks |
|---|---|---|
| `api_request_logs` | data_source_id, endpoint, params_hash, http_status, duration_ms, credits_used, cache_hit, error_code, response_path, requested_at | ix (data_source_id, requested_at), ix params_hash |
| `api_usage_daily` | data_source_id, usage_date, request_count, credits_used, limit_reported | (data_source_id, usage_date) |

API anahtarı hiçbir sütuna yazılmaz.

## Tahmin ve öğrenme

| Tablo | Önemli sütunlar | Benzersiz / indeks |
|---|---|---|
| `model_versions` | sport_id, name, version, status (aday, etkin, emekli), trained_from, trained_to, approved_at, approved_by | (sport_id, name, version) |
| `model_parameters` | model_version_id, league_id, param_key, param_value | (model_version_id, league_key, param_key) |
| `model_evaluations` | model_version_id, league_id, market_id, test_from, test_to, sample_size, brier, log_loss, calibration (JSON), roi, baseline_version_id, p_value | ix model_version_id |
| `analysis_sessions` | user_id, sport_id, target_date, filters (JSON), status, started_at, finished_at, match_count | ix started_at |
| `predictions` | analysis_session_id, match_id, model_version_id, market_selection_id, line_value, probability, push_probability, fair_odds, odds_snapshot_id, offered_odds, implied_probability, fair_market_probability, bookmaker_margin, expected_value, confidence, data_cutoff_at, passed_filters, explanation (JSON), created_at | (analysis_session_id, match_id, model_version_id, market_selection_id, line_value) |
| `prediction_features` | prediction_id, features (JSON), feature_version, source_summary (JSON) | prediction_id |
| `prediction_results` | prediction_id, outcome, actual_total, brier, log_loss, market_brier, market_log_loss, closing_odds, closing_probability, settled_at | prediction_id |
| `model_searches` | sport_id, baseline_version_id, candidate_version_id, status (running/done/cancelled), train_from, test_from, test_to, state (JSON), message | ix status |

- Filtreye takılan tahminler de saklanır (`passed_filters = 0`). Böylece yalnızca seçilen tahminlerden öğrenme yanlılığı oluşmaz.
- `data_cutoff_at`, maç başlangıcından önce olmak zorunda. Uygulama aksini kaydetmez.
- Aynı maç günde birkaç kez analiz edilirse hepsi saklanır, performansta maç başına **maçtan önceki son** tahmin sayılır.
- Tam sayı çizgilerde iade olasılığı (`push_probability`) ayrıca tutulur. Bu durumda EV = olasılık × oran + iade olasılığı − 1.
- Tüm liglerde geçerli parametrede `league_id` boştur. Benzersizlik, boş değeri 0 sayan `league_key` sütunuyla sağlanır.

## Kasa ve gerçek bahisler

| Tablo | Önemli sütunlar | Benzersiz / indeks |
|---|---|---|
| `bankroll` | user_id, name, currency, initial_balance, unit_stake, opened_at, is_active | (user_id, name) |
| `bets` | bankroll_id, prediction_id (boş olabilir), match_id, market_selection_id, bookmaker_id, line_value, odds, model_probability, fair_odds, model_version_id, data_source_id, stake, status, payout, placed_at, settled_at | ix (bankroll_id, placed_at), ix status |
| `bankroll_transactions` | bankroll_id, bet_id, type (açılış, yatırma, çekme, bahis, ödeme, iade, düzeltme), amount, balance_after, created_at | ix (bankroll_id, created_at) |

- `bets` ile `predictions` ayrı tablolardır. Gerçek bahis bir tahmine bağlanabilir ama tahmin kaydını değiştirmez.
- Bahis durumları: bekliyor, kazandı, kaybetti, iade, yarım kazandı, yarım kaybetti.
- Güncel bakiye hareketlerin toplamıdır. Bahis kaydı ile hareket aynı veritabanı işleminde yazılır.
