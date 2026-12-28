-- Tempobet: kullanıcının adresini verdiği ya da yapıştırdığı lig sayfasından okunan kıyas oranı. Kendiliğinden okunmaz, bu yüzden kaynak kapalıdır.
INSERT INTO data_sources (code, name, is_active) VALUES ('tempobet', 'Tempobet (elle okutulan sayfa)', 0);

INSERT INTO bookmakers (code, name, is_manual) VALUES ('tempobet', 'Tempobet', 0);
