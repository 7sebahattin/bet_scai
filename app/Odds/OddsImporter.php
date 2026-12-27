<?php
declare(strict_types=1);

namespace App\Odds;

use App\Core\Database;

/** Kaynaktaki maçları kendi maçlarımızla eşleştirip oranlarını kaydeder. */
final class OddsImporter
{
    private const HOURS_APART = 36;
    /** Takımı ayırt etmeyen sözcükler */
    private const COMMON = ['fc', 'afc', 'cf', 'ac', 'as', 'sc', 'sv', 'us', 'ss', 'ssc', 'rc', 'rcd', 'ca', 'cd', 'ud', 'vfl', 'vfb', 'tsg', 'fsv', 'fsc', 'bc', 'cfc', 'aj', 'es', 'ogc', 'osc', 'hsc', 'sco', 'acf', 'club', 'calcio', 'de', 'and'];
    private const LETTERS = ['á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'í' => 'i', 'î' => 'i', 'ó' => 'o', 'ô' => 'o', 'ö' => 'o', 'ú' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n', 'ß' => 'ss'];

    /** @var array<int, list<list<string>>> Takım => bilinen adlarının sözcükleri */
    private array $names = [];

    public function __construct(private readonly Database $db)
    {
    }

    /** @param list<array<string, mixed>> $events OddsReader::events() */
    public function import(array $events, string $league): string
    {
        $matches = $this->db->rows("SELECT m.id, m.home_team_id, m.away_team_id, COALESCE(m.kickoff_at, CONCAT(m.match_date, ' 15:00:00')) AS start FROM matches m JOIN seasons s ON s.id = m.season_id JOIN leagues l ON l.id = s.league_id
            WHERE l.code = ? AND m.status = 'scheduled' AND m.match_date > ?", [$league, gmdate('Y-m-d', time() - 3 * 86400)]);
        $saved = 0;
        $missing = [];
        foreach ($events as $event) {
            if ($event['start'] <= time() || $event['quotes'] === []) {
                continue; // Maç başladıktan sonraki oran kullanılmaz.
            }
            $found = array_values(array_filter($matches, fn (array $m): bool => abs(strtotime($m['start'] . ' UTC') - $event['start']) < self::HOURS_APART * 3600
                && $this->isTeam((int) $m['home_team_id'], $event['home']) && $this->isTeam((int) $m['away_team_id'], $event['away'])));
            if (count($found) !== 1) {
                $missing[] = $event['home'] . ' - ' . $event['away'];
                continue;
            }
            $this->db->transaction(function () use ($event, $found): void {
                foreach ($event['quotes'] as $quote) {
                    (new OddsBook($this->db))->save((int) $found[0]['id'], $quote['bookmaker'], $quote['market'], $quote['line'], $quote['odds'], OddsFiles::SOURCE);
                }
                (new OddsBook($this->db))->attach((int) $found[0]['id']);
            });
            $saved++;
        }
        return "$saved maçın oranı kaydedildi." . ($missing === [] ? '' : ' Eşleşmeyen: ' . implode(', ', $missing) . '.');
    }

    /** Adlardan biri ötekinin bütün ayırt edici sözcüklerini içeriyorsa aynı takımdır. Rakip ve tarih de tuttuğu için karışmaz. */
    private function isTeam(int $id, string $name): bool
    {
        $this->names[$id] ??= array_map(self::words(...), array_column($this->db->rows("SELECT name FROM teams WHERE id = ? UNION SELECT SUBSTRING(external_id, LOCATE(':', external_id) + 1) FROM external_ids WHERE entity_type = 'team' AND entity_id = ?", [$id, $id]), 'name'));
        $words = self::words($name);
        return $words !== [] && array_any($this->names[$id], static fn (array $known): bool => $known !== [] && (array_diff($known, $words) === [] || array_diff($words, $known) === []));
    }

    /** @return list<string> */
    private static function words(string $name): array
    {
        $plain = str_replace('los angeles', 'la', strtr(mb_strtolower($name), self::LETTERS));
        return array_values(array_filter(preg_split('/[^a-z0-9]+/', $plain) ?: [], static fn (string $w): bool => $w !== '' && (!ctype_digit($w) || $w === '76') && !in_array($w, self::COMMON, true)));
    }
}
