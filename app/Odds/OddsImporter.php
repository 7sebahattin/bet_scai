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
    private const LETTERS = ['á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'í' => 'i', 'î' => 'i', 'ó' => 'o', 'ô' => 'o', 'ö' => 'o', 'ú' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n', 'ß' => 'ss', 'ı' => 'i', 'ş' => 's', 'ğ' => 'g', "\u{0307}" => ''];
    /** Türkçe bültendeki kısa ya da çevrilmiş adlar */
    private const TURKISH = ['paris sg' => 'paris saint germain', 'marsilya' => 'marseille', 'munih' => 'munchen'];
    /** Tek takımdan tanınan maçın saati en çok bu kadar farklı olabilir. */
    private const CLOSE_HOURS = 3;

    /** @var array<int, list<list<string>>> Takım => bilinen adlarının sözcükleri */
    private array $names = [];

    public function __construct(private readonly Database $db)
    {
    }

    /**
     * @param list<array<string, mixed>> $events OddsReader::events() ya da IddaaBulletin::events() içindeki bir lig
     * @param bool $oneTeam Adlar başka dildeyse: aynı ligde, aynı saatte tek takımın tutması yeter, çünkü bir takım o saatte tek maç oynar.
     */
    public function import(array $events, string $league, string $source = OddsFiles::SOURCE, bool $oneTeam = false): string
    {
        $matches = $this->db->rows("SELECT m.id, m.home_team_id, m.away_team_id, m.kickoff_at, COALESCE(m.kickoff_at, CONCAT(m.match_date, ' 15:00:00')) AS start FROM matches m JOIN seasons s ON s.id = m.season_id JOIN leagues l ON l.id = s.league_id
            WHERE l.code = ? AND m.status = 'scheduled' AND m.match_date > ?", [$league, gmdate('Y-m-d', time() - 3 * 86400)]);
        $saved = 0;
        $missing = $partial = [];
        foreach ($events as $event) {
            if ($event['start'] <= time() || $event['quotes'] === []) {
                continue; // Maç başladıktan sonraki oran kullanılmaz.
            }
            [$match, $both] = $this->find($matches, $event, $oneTeam);
            if ($match === null) {
                $missing[] = $event['home'] . ' - ' . $event['away'];
                continue;
            }
            if (!$both) {
                $partial[] = $event['home'] . ' - ' . $event['away'];
            }
            $this->db->transaction(function () use ($event, $match, $source): void {
                foreach ($event['quotes'] as $quote) {
                    (new OddsBook($this->db))->save($match, $quote['bookmaker'], $quote['market'], $quote['line'], $quote['odds'], $source);
                }
                (new OddsBook($this->db))->attach($match);
            });
            $saved++;
        }
        return "$saved maçın oranı kaydedildi." . ($missing === [] ? '' : ' Eşleşmeyen: ' . implode(', ', $missing) . '.') . ($partial === [] ? '' : ' Tek takımdan tanınan: ' . implode(', ', $partial) . '.');
    }

    /**
     * Olayın kendi maçlarımızdaki karşılığı.
     *
     * @param list<array<string, mixed>> $matches id, home_team_id, away_team_id, kickoff_at, start
     * @param array{home: string, away: string, start: int} $event
     * @return array{?int, bool} Maç; ikinci değer, iki takımın adı da tuttuysa true
     */
    public function find(array $matches, array $event, bool $oneTeam): array
    {
        $scores = array_map(fn (array $m): int => $this->score($m, $event), $matches);
        $close = static fn (int $i): bool => $matches[$i]['kickoff_at'] !== null && abs(strtotime($matches[$i]['kickoff_at'] . ' UTC') - $event['start']) <= self::CLOSE_HOURS * 3600;
        $found = array_keys($scores, 2, true);
        // NBA'de aynı iki takım art arda iki gün oynayabilir; saati uyan seçilir.
        $found = count($found) > 1 ? array_values(array_filter($found, $close)) : $found;
        if ($found !== [] || !$oneTeam) {
            return [count($found) === 1 ? (int) $matches[$found[0]]['id'] : null, true];
        }
        $found = array_values(array_filter(array_keys($scores, 1, true), $close));
        return [count($found) === 1 ? (int) $matches[$found[0]]['id'] : null, false];
    }

    /** Tarihi uyan maçta kaç takımın adı tutuyor? @param array<string, mixed> $match @param array<string, mixed> $event */
    private function score(array $match, array $event): int
    {
        return abs(strtotime($match['start'] . ' UTC') - $event['start']) >= self::HOURS_APART * 3600 ? 0
            : (int) $this->isTeam((int) $match['home_team_id'], $event['home']) + (int) $this->isTeam((int) $match['away_team_id'], $event['away']);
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
        $plain = strtr(str_replace('los angeles', 'la', strtr(mb_strtolower($name), self::LETTERS)), self::TURKISH);
        return array_values(array_filter(preg_split('/[^a-z0-9]+/', $plain) ?: [], static fn (string $w): bool => $w !== '' && (!ctype_digit($w) || $w === '76') && !in_array($w, self::COMMON, true)));
    }
}
