<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\App;
use App\Odds\Decision;
use App\Odds\IddaaBulletin;
use DateTimeImmutable;
use DateTimeZone;

final class DashboardService
{
    /** @return array<string, mixed> */
    public function summary(): array
    {
        $db = App::db();
        (new BetService($db))->settle();
        (new ResultService($db))->settle();
        $istanbul = new DateTimeZone('Europe/Istanbul');
        $today = new DateTimeImmutable('today', $istanbul);
        $utc = static fn (DateTimeImmutable $time): string => $time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $day = [$utc($today), $utc($today->modify('+1 day'))];
        $month = [$utc($today->modify('first day of this month')), $utc($today->modify('first day of next month'))];

        $bankroll = $db->row('SELECT b.currency, (SELECT COALESCE(SUM(t.amount), 0) FROM bankroll_transactions t WHERE t.bankroll_id = b.id) AS balance
            FROM bankroll b WHERE b.is_active = 1 ORDER BY b.id LIMIT 1');
        $profit = 'SELECT COALESCE(SUM(payout - stake), 0) AS profit, COUNT(*) AS settled FROM bets WHERE status <> \'pending\'';

        return [
            'bankroll' => $bankroll,
            'taken' => (new PaperService($db))->latest(8),
            'iddaaRead' => $db->value('SELECT imported_at FROM data_files WHERE file_key = ?', [IddaaBulletin::KEY]) ?: null,
            'today' => (new ValueService($db))->today(),
            'strong' => (new ValueService($db))->strong(),
            'paper' => array_map(static fn (string $source): array => (new PaperService($db))->account($source), array_combine(array_keys(Decision::SOURCES), array_keys(Decision::SOURCES))),
            'analysesToday' => (int) $db->value('SELECT COUNT(*) FROM analysis_sessions WHERE started_at >= ? AND started_at < ? AND filters NOT LIKE \'%"otomatik"%\'', $day),
            'predictionCount' => (int) $db->value('SELECT COUNT(DISTINCT match_id) FROM predictions'),
            'betCount' => (int) $db->value('SELECT COUNT(*) FROM bets'),
            'profitTotal' => $db->row($profit),
            'profitDay' => $db->row($profit . ' AND settled_at >= ? AND settled_at < ?', $day),
            'profitMonth' => $db->row($profit . ' AND settled_at >= ? AND settled_at < ?', $month),
            'predictions' => (new PredictionService($db))->recent(8),
            'nbaPredictions' => (new BasketballService($db))->recent(5),
            'sources' => $db->rows('SELECT d.name, d.is_active, d.daily_limit, d.monthly_limit, d.per_minute_limit,
                    (SELECT l.requested_at FROM api_request_logs l WHERE l.data_source_id = d.id AND l.error_code IS NULL ORDER BY l.requested_at DESC LIMIT 1) AS last_success,
                    (SELECT COALESCE(SUM(u.request_count), 0) FROM api_usage_daily u WHERE u.data_source_id = d.id AND u.usage_date = ?) AS used_today,
                    (SELECT COALESCE(SUM(u.credits_used), 0) FROM api_usage_daily u WHERE u.data_source_id = d.id AND u.usage_date >= ?) AS used_month
                FROM data_sources d WHERE d.code NOT IN (\'manual\', \'football_data_uk\', \'tempobet\') ORDER BY d.id', [gmdate('Y-m-d'), gmdate('Y-m-01')]),
        ];
    }
}
