<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\DashboardRepository;
use App\Utils\AuthService;
use flight\database\SimplePdo;
use flight\Engine;
use DateTimeImmutable;
use DateInterval;

final class DashboardController
{
    /** @var Engine */
    private $app;
    /** @var DashboardRepository */
    private $dashboard;
    /** @var AuthService */
    private $auth;

    public function __construct(Engine $app, SimplePdo $db, AuthService $auth)
    {
        $this->app = $app;
        $this->dashboard = new DashboardRepository($db);
        $this->auth = $auth;
    }

    public function index(): void
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            $this->app->halt(401, 'Connexion requise.');
            return;
        }
        $today = new DateTimeImmutable('today');
        $query = $this->app->request()->query;
        $from = $this->validDate($query->from ?? null) ?? $today->sub(new DateInterval('P6D'));
        $to = $this->validDate($query->to ?? null) ?? $today;
        if ($to > $today) {
            $to = $today;
        }
        if ($from > $to) {
            $from = $to;
        }
        if ($from->diff($to)->days > 30) {
            $from = $to->sub(new DateInterval('P30D'));
        }
        $fromDate = $from->format('Y-m-d');
        $toDate = $to->format('Y-m-d');
        $isManager = in_array($user['role'], [AuthService::ROLE_MANAGER, AuthService::ROLE_ADMIN], true);
        $summary = $this->dashboard->summarize($fromDate, $toDate, $user['id'], $isManager);
        $maxRevenue = 0.0;
        foreach ($summary['series'] as $point) {
            $maxRevenue = max($maxRevenue, $point['revenue']);
        }
        $points = [];
        $count = count($summary['series']);
        foreach ($summary['series'] as $index => $point) {
            $x = $count < 2 ? 450 : 40 + (880 * $index / ($count - 1));
            $y = $maxRevenue <= 0 ? 150 : 150 - (120 * $point['revenue'] / $maxRevenue);
            $points[] = number_format($x, 1, '.', '') . ',' . number_format($y, 1, '.', '');
        }

        $this->app->render('dashboard/index', array_merge($summary, [
            'title' => 'Tableau de bord',
            'from' => $fromDate,
            'to' => $toDate,
            'chart_points' => implode(' ', $points),
            'auth_user' => $user,
            'flash' => $this->auth->consumeFlash(),
        ]));
    }

    /** @param mixed $value */
    private function validDate($value): ?DateTimeImmutable
    {
        if (!is_string($value)) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($date === false || $date->format('Y-m-d') !== $value) {
            return null;
        }
        return $date;
    }
}
