<?php

declare(strict_types=1);

namespace App\Repository;

use flight\database\SimplePdo;
use PDO;
use DateTimeImmutable;
use DateInterval;

final class DashboardRepository
{
    /** @var SimplePdo */
    private $db;

    public function __construct(SimplePdo $db)
    {
        $this->db = $db;
    }

    /**
     * @return array{today_orders:int,today_revenue:float,pending_orders:int,period_orders:int,period_revenue:float,series:array<int,array{date:string,revenue:float}>}
     */
    public function summarize(string $from, string $to, int $userId, bool $manager): array
    {
        $today = new DateTimeImmutable('today');
        $tomorrow = $today->add(new DateInterval('P1D'));
        $scope = ' AND user_id = ?';
        $scopeParams = [$userId];
        if ($manager) {
            $scope = '';
            $scopeParams = [];
        }
        $today = $this->db->runQuery(
            "SELECT
                SUM(CASE WHEN cree_le >= ? AND cree_le < ? THEN 1 ELSE 0 END) AS orders_count,
                SUM(CASE WHEN cree_le >= ? AND cree_le < ? AND statut IN ('servie', 'payee') THEN total ELSE 0 END) AS revenue,
                SUM(CASE WHEN statut IN ('en_attente', 'en_preparation') THEN 1 ELSE 0 END) AS pending
             FROM commandes
             WHERE deleted_at IS NULL" . $scope,
            array_merge(
                [
                    $today->format('Y-m-d 00:00:00'),
                    $tomorrow->format('Y-m-d 00:00:00'),
                    $today->format('Y-m-d 00:00:00'),
                    $tomorrow->format('Y-m-d 00:00:00'),
                ],
                $scopeParams
            )
        )->fetch(PDO::FETCH_ASSOC);
        $endExclusive = (new DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d');
        $period = $this->db->runQuery(
            "SELECT COUNT(*) AS orders_count,
                    COALESCE(SUM(CASE WHEN statut IN ('servie', 'payee') THEN total ELSE 0 END), 0) AS revenue
             FROM commandes
             WHERE deleted_at IS NULL
               AND cree_le >= ? AND cree_le < ?" . $scope,
            array_merge([$from . ' 00:00:00', $endExclusive . ' 00:00:00'], $scopeParams)
        )->fetch(PDO::FETCH_ASSOC);
        $grouped = $this->db->runQuery(
            "SELECT date(cree_le) AS jour,
                    COALESCE(SUM(CASE WHEN statut IN ('servie', 'payee') THEN total ELSE 0 END), 0) AS revenue
             FROM commandes
             WHERE deleted_at IS NULL
               AND cree_le >= ? AND cree_le < ?" . $scope . "
             GROUP BY date(cree_le) ORDER BY jour",
            array_merge([$from . ' 00:00:00', $endExclusive . ' 00:00:00'], $scopeParams)
        )->fetchAll(PDO::FETCH_ASSOC);
        $byDate = [];
        foreach (is_array($grouped) ? $grouped : [] as $row) {
            if (is_array($row)) {
                $byDate[(string) $row['jour']] = (float) $row['revenue'];
            }
        }
        $series = [];
        $cursor = new DateTimeImmutable($from);
        $lastDay = new DateTimeImmutable($to);
        while ($cursor <= $lastDay) {
            $date = $cursor->format('Y-m-d');
            $series[] = ['date' => $date, 'revenue' => $byDate[$date] ?? 0.0];
            $cursor = $cursor->add(new DateInterval('P1D'));
        }

        return [
            'today_orders' => (int) ($today['orders_count'] ?? 0),
            'today_revenue' => (float) ($today['revenue'] ?? 0),
            'pending_orders' => (int) ($today['pending'] ?? 0),
            'period_orders' => (int) ($period['orders_count'] ?? 0),
            'period_revenue' => (float) ($period['revenue'] ?? 0),
            'series' => $series,
        ];
    }
}
