<?php

declare(strict_types=1);

namespace InfraPilot\Controllers;

use InfraPilot\Alerts\AlertEngine;
use InfraPilot\Core\Audit;
use InfraPilot\Core\Auth;
use InfraPilot\Core\Database;
use InfraPilot\Core\Response;
use InfraPilot\Monitoring\DeviceStatus;

final class AlertController extends Controller
{
    public function index(): Response
    {
        $status = $this->req->str('status', 'active');
        $severity = $this->req->str('severity');
        $where = [];
        $params = [];
        if ($status === 'active') {
            $where[] = "a.status <> 'resolved'";
        } elseif (in_array($status, ['open', 'acknowledged', 'resolved'], true)) {
            $where[] = 'a.status = ?';
            $params[] = $status;
        }
        if (in_array($severity, ['info', 'warning', 'critical'], true)) {
            $where[] = 'a.severity = ?';
            $params[] = $severity;
        }
        $q = $this->req->str('q');
        if ($q !== '') {
            $where[] = '(a.title LIKE ? OR d.name LIKE ?)';
            $like = '%' . addcslashes($q, '%_\\') . '%';
            array_push($params, $like, $like);
        }
        $page = max(1, $this->req->int('page', 1));
        $per = 50;
        $whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        $total = (int) Database::value("SELECT COUNT(*) FROM alerts a LEFT JOIN devices d ON d.id = a.device_id$whereSql", $params);
        $alerts = Database::all(
            "SELECT a.*, d.name AS device_name, u.name AS ack_name FROM alerts a
             LEFT JOIN devices d ON d.id = a.device_id LEFT JOIN users u ON u.id = a.acknowledged_by
             $whereSql ORDER BY a.status = 'resolved', FIELD(a.severity, 'critical', 'warning', 'info'), a.created_at DESC
             LIMIT $per OFFSET " . (($page - 1) * $per),
            $params
        );
        $counts = Database::one("SELECT COALESCE(SUM(status='open'),0) AS open, COALESCE(SUM(status='acknowledged'),0) AS acknowledged,
                                        COALESCE(SUM(status <> 'resolved' AND severity='critical'),0) AS critical FROM alerts") ?? [];
        return $this->view('alerts/index', [
            'title' => 'Alerts',
            'alerts' => $alerts,
            'counts' => $counts,
            'filters' => ['status' => $status, 'severity' => $severity, 'q' => $q],
            'page' => $page,
            'pages' => max(1, (int) ceil($total / $per)),
            'total' => $total,
        ]);
    }

    public function ack(int $id): Response
    {
        if ((new AlertEngine())->acknowledge($id, (int) Auth::id())) {
            Audit::log('alert.acknowledge', 'alert', $id);
            return $this->redirect($this->returnTo(), 'success', 'Alert acknowledged.');
        }
        return $this->redirect($this->returnTo(), 'warning', 'Alert was already acknowledged or resolved.');
    }

    public function resolve(int $id): Response
    {
        $alert = Database::one('SELECT device_id FROM alerts WHERE id = ?', [$id]) ?? $this->notFound();
        if ((new AlertEngine())->manualResolve($id)) {
            if ($alert['device_id']) {
                DeviceStatus::recompute((int) $alert['device_id']);
            }
            Audit::log('alert.resolve', 'alert', $id);
            return $this->redirect($this->returnTo(), 'success', 'Alert resolved. If the problem persists, monitoring will raise a new alert.');
        }
        return $this->redirect($this->returnTo(), 'warning', 'Alert was already resolved.');
    }

    private function returnTo(): string
    {
        $r = (string) ($this->req->post['return'] ?? '/alerts');
        return preg_match('#^/[a-z0-9/_-]*$#i', $r) ? $r : '/alerts';
    }
}
