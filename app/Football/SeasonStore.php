<?php
declare(strict_types=1);

namespace App\Football;

use App\Core\Database;

final class SeasonStore
{
    /** Sezon kaydını bulur, yoksa oluşturur. */
    public static function id(Database $db, string $league, int $start): int
    {
        $label = DataFiles::label($start);
        $find = "SELECT s.id FROM seasons s JOIN leagues l ON l.id = s.league_id JOIN sports p ON p.id = l.sport_id WHERE p.code = 'football' AND l.code = ? AND s.label = ?";
        $id = $db->value($find, [$league, $label]);
        if ($id === false) {
            $db->run("INSERT INTO seasons (league_id, label) SELECT l.id, ? FROM leagues l JOIN sports p ON p.id = l.sport_id WHERE p.code = 'football' AND l.code = ?", [$label, $league]);
            $id = $db->pdo->lastInsertId();
        }
        return (int) $id;
    }
}
