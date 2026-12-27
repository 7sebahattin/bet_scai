<?php
declare(strict_types=1);

/** uygulama_testi.sh için uydurma maçlar yükler; tabloları silmez. */
require __DIR__ . '/ortak.php';

use App\Football\DataFiles;
use App\Football\MatchData;
use App\Football\MatchImporter;

// Testte dış kaynağa istek gitmesin
$db->run("UPDATE data_sources SET base_url = 'https://127.0.0.1:9'");
(new MatchImporter($db))->import([
    new MatchData(1, 'Arsenal FC', 'Chelsea FC', gmdate('Y-m-d', time() - 9 * 86400), gmdate('Y-m-d H:i:s', time() - 9 * 86400), true, 2, 1),
    new MatchData(20, 'Chelsea FC', 'Arsenal FC', gmdate('Y-m-d', time() + 60 * 86400), null, false),
], 'openfootball', 'E0', DataFiles::currentSeason());
