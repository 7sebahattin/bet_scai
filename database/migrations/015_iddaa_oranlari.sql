-- iddaa bülteni: günde bir kez okunan standart oranlar. Kapatmak için is_active = 0 yapılır.
INSERT INTO data_sources (code, name, base_url, is_active) VALUES ('iddaa', 'iddaa bülteni', 'https://sportsbookv2.iddaa.com', 1);

INSERT INTO bookmakers (code, name, is_manual) VALUES ('iddaa', 'iddaa', 0);
