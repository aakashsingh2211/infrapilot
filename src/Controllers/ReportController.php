<?php

declare(strict_types=1);

namespace InfraPilot\Controllers;

use InfraPilot\Core\Response;
use InfraPilot\Core\Settings;
use InfraPilot\Services\ReportService;

final class ReportController extends Controller
{
    public function index(): Response
    {
        return $this->view('reports/index', ['title' => 'Reports', 'types' => ReportService::TYPES]);
    }

    public function show(): Response
    {
        $type = $this->req->str('type', 'daily');
        if (!isset(ReportService::TYPES[$type])) {
            $this->notFound();
        }
        [$from, $to, $fromLocal, $toLocal] = $this->range($type);
        $format = $this->req->str('format', 'html');
        $data = match ($type) {
            'daily' => ReportService::summary($from, $to),
            'availability' => ['devices' => ReportService::deviceAvailability($from, $to), 'checks' => ReportService::checkAvailability($from, $to)],
            'uptime' => ['devices' => ReportService::deviceAvailability($from, $to)],
            'incidents' => ['incidents' => ReportService::incidents($from, $to, $this->req->str('severity', 'critical') === 'all' ? null : 'critical')],
            'disks' => ['disks' => ReportService::disks()],
        };

        if ($format === 'csv') {
            return $this->csv($type, $data);
        }
        return $this->view('reports/show', [
            'title' => ReportService::TYPES[$type],
            'type' => $type,
            'report' => $data,
            'from' => $from,
            'to' => $to,
            'fromLocal' => $fromLocal,
            'toLocal' => $toLocal,
            'print' => $format === 'print',
            'org' => Settings::get('org_name'),
        ], $format === 'print' ? 'layout-print' : 'layout');
    }

    /** Resolve the UTC date range. Inputs are local dates (organisation timezone). */
    private function range(string $type): array
    {
        $tz = new \DateTimeZone(Settings::get('timezone', 'UTC') ?: 'UTC');
        $defaultDays = match ($type) {
            'daily' => 1,
            'availability', 'incidents' => 7,
            default => 30,
        };
        $toIn = $this->req->str('to');
        $fromIn = $this->req->str('from');
        $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', $toIn) ? new \DateTimeImmutable($toIn . ' 23:59:59', $tz) : new \DateTimeImmutable('now', $tz);
        $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromIn) ? new \DateTimeImmutable($fromIn . ' 00:00:00', $tz) : $to->modify("-$defaultDays days");
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        $utc = new \DateTimeZone('UTC');
        return [$from->setTimezone($utc)->format('Y-m-d H:i:s'), $to->setTimezone($utc)->format('Y-m-d H:i:s'), $from->format('Y-m-d'), $to->format('Y-m-d')];
    }

    private function csv(string $type, array $data): Response
    {
        $name = 'infrapilot-' . $type . '-' . gmdate('Ymd-His') . '.csv';
        return match ($type) {
            'daily' => Response::csv($name, ['metric', 'value'], [
                ['devices_total', $data['devices']['total'] ?? 0], ['devices_online', $data['devices']['up'] ?? 0],
                ['devices_offline', $data['devices']['down'] ?? 0], ['devices_warning', $data['devices']['warning'] ?? 0],
                ['availability_percent', $data['availability']], ['alerts_opened', $data['alerts']['opened'] ?? 0],
                ['alerts_critical', $data['alerts']['critical'] ?? 0], ['alerts_open_now', $data['open_alerts']],
            ]),
            'availability', 'uptime' => Response::csv($name, ['device', 'ip_address', 'type', 'location', 'status', 'samples', 'availability_percent', 'avg_response_ms'],
                array_map(static fn ($r) => [$r['name'], $r['ip_address'], $r['device_type'], $r['location'], $r['status'], $r['samples'], $r['availability'], $r['avg_ms']], $data['devices'])),
            'incidents' => Response::csv($name, ['opened_utc', 'device', 'severity', 'title', 'status', 'acknowledged_by', 'resolved_utc', 'duration_minutes'],
                array_map(static fn ($r) => [$r['created_at'], $r['device_name'], $r['severity'], $r['title'], $r['status'], $r['ack_name'], $r['resolved_at'], round((int) $r['duration_s'] / 60, 1)], $data['incidents'])),
            'disks' => Response::csv($name, ['device', 'volume', 'total_gb', 'used_gb', 'free_gb', 'used_percent', 'source', 'updated_utc'],
                array_map(static fn ($r) => [$r['device_name'], $r['mount'], $r['total_gb'], $r['used_gb'], round((float) $r['total_gb'] - (float) $r['used_gb'], 2), $r['used_percent'], $r['source'], $r['updated_at']], $data['disks'])),
            default => $this->notFound(),
        };
    }
}
