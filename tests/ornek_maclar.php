<?php
declare(strict_types=1);

/** uygulama_testi.sh için uydurma maçlar yükler; tabloları silmez. */
require __DIR__ . '/ortak.php';

use App\Football\DataFiles;
use App\Football\MatchData;
use App\Football\MatchImporter;

(new MatchImporter($db))->import([
    new MatchData(1, 'Arsenal FC', 'Chelsea FC', '2026-08-15', '2026-08-15 14:00:00', true, 2, 1),
    new MatchData(20, 'Chelsea FC', 'Arsenal FC', '2027-03-06', null, false),
], 'openfootball', 'E0', DataFiles::currentSeason());
