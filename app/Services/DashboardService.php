<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\App;
use DateTimeImmutable;
use DateTimeZone;

final class DashboardService
{
    /** @return array<string, mixed> */
    public function summary(): array
    {
        $db = App::db();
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
            'analysesToday' => (int) $db->value('SELECT COUNT(*) FROM analysis_sessions WHERE started_at >= ? AND started_at < ?', $day),
            'predictionCount' => (int) $db->value('SELECT COUNT(*) FROM predictions'),
            'betCount' => (int) $db->value('SELECT COUNT(*) FROM bets'),
            'profitTotal' => $db->row($profit),
            'profitDay' => $db->row($profit . ' AND settled_at >= ? AND settled_at < ?', $day),
            'profitMonth' => $db->row($profit . ' AND settled_at >= ? AND settled_at < ?', $month),
            'predictions' => $db->rows('SELECT h.name AS home, a.name AS away, k.name AS market, s.name AS selection, k.has_line, p.line_value,
                    p.probability, p.offered_odds, p.expected_value, p.created_at
                FROM predictions p JOIN matches m ON m.id = p.match_id JOIN teams h ON h.id = m.home_team_id JOIN teams a ON a.id = m.away_team_id
                JOIN market_selections s ON s.id = p.market_selection_id JOIN markets k ON k.id = s.market_id
                ORDER BY p.id DESC LIMIT 8'),
            'sources' => $db->rows('SELECT d.name, d.is_active, d.daily_limit, d.monthly_limit, d.per_minute_limit,
                    (SELECT MAX(l.requested_at) FROM api_request_logs l WHERE l.data_source_id = d.id AND l.error_code IS NULL) AS last_success,
                    (SELECT COALESCE(SUM(u.request_count), 0) FROM api_usage_daily u WHERE u.data_source_id = d.id AND u.usage_date = ?) AS used_today,
                    (SELECT COALESCE(SUM(u.credits_used), 0) FROM api_usage_daily u WHERE u.data_source_id = d.id AND u.usage_date >= ?) AS used_month
                FROM data_sources d WHERE d.code NOT IN (\'manual\', \'football_data_uk\') ORDER BY d.id', [gmdate('Y-m-d'), gmdate('Y-m-01')]),
        ];
    }
}
