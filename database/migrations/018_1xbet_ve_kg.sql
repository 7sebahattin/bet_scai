-- 1xBet: The Odds API yanıtında zaten gelen oranı ayrıca saklanır, yalnızca kıyas içindir.
INSERT INTO bookmakers (code, name, is_manual) VALUES ('onexbet', '1xBet', 0);

-- Karşılıklı gol: iddaa bülteninden. İzlenir, bahis kararına katılmaz.
INSERT INTO markets (sport_id, code, name, has_line) SELECT id, 'BTTS', 'Karşılıklı gol', 0 FROM sports WHERE code = 'football';

INSERT INTO market_selections (market_id, code, name, sort_order) SELECT id, 'YES', 'KG Var', 1 FROM markets WHERE code = 'BTTS' UNION ALL SELECT id, 'NO', 'KG Yok', 2 FROM markets WHERE code = 'BTTS';
