# REST API v1

Base URL: `https://YOUR-SERVER/api/v1`. All responses are JSON.

## Authentication

* **User endpoints** — personal API token created under **My account → Personal API tokens** (`ipk_…`).
  The token acts with the owner's role. Rate limit: 120 requests/minute/token (configurable).
* **Agent endpoints** — per-device agent token (`ipa_…`).

Send `Authorization: Bearer <token>` (or `X-Api-Key: <token>`). Errors: `401` bad/missing token, `403` role not
allowed or API disabled, `404` not found, `413` payload too large, `422` validation error, `429` rate limited.

## User endpoints

### `GET /status`
```json
{ "devices": {"total": 17, "up": 12, "down": 1, "warning": 4, "other": 0},
  "availability_24h": 99.36, "open_alerts": {"critical": 3, "warning": 2, "total": 5},
  "version": "1.0.0", "generated_at": "2026-12-06T03:45:00+00:00" }
```

### `GET /devices`
List devices: `id, name, hostname, ip_address, device_type, location, department, os, device_group, tags, status, last_seen_at, monitoring_enabled`.

### `GET /devices/{id}`
Device plus `checks`, `latest_metrics` and `disks`.

### `POST /devices` (operator or admin)
```bash
curl -X POST https://YOUR-SERVER/api/v1/devices -H "Authorization: Bearer ipk_…" -H "Content-Type: application/json" \
     -d '{"name":"SW-CORE-02","ip_address":"192.0.2.3","device_type":"switch","location":"HQ","ping":"1"}'
```
`201 Created` with the new device. `"ping":"1"` also creates a ping check.

### `GET /alerts?status=active|open|acknowledged|resolved|all`
Up to 500 alerts, newest first.

### `POST /alerts/{id}/ack` (operator or admin)
`200 {"acknowledged": true}` or `409` if it was not open.

## Agent endpoints

### `POST /agent/report`
```json
{ "agent_version": "1.0.0", "platform": "linux", "hostname": "app01", "os_name": "Ubuntu 24.04 LTS",
  "kernel": "6.8.0", "cpu_cores": 4, "cpu_percent": 12.5, "mem_percent": 41.2, "mem_total_mb": 8192,
  "uptime_seconds": 86400, "disks": [{"mount": "/", "total_gb": 80, "used_gb": 31.5}] }
```
All fields optional; percentages are clamped to 0–100; max 64 disks; max body 64 KB. Rate limit 30/minute/agent.
Response: `{"ok": true, "device_id": 4, "next_report_seconds": 60}`.

### `POST /agent/backup`
```json
{ "job": "Nightly VM backup", "status": "success", "message": "14 VMs", "size_mb": 412000, "expected_every_hours": 24 }
```

## Unauthenticated

`GET /health` → `{"status":"ok","database":true,"installed":true}` (503 if the database is unreachable). Use it for load-balancer and uptime checks.
