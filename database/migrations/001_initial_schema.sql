-- InfraPilot initial schema (MySQL 8 / MariaDB 10.6+)
-- All timestamps are stored in UTC.

CREATE TABLE IF NOT EXISTS users (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name            VARCHAR(120) NOT NULL,
    email           VARCHAR(190) NOT NULL,
    password_hash   VARCHAR(255) NOT NULL,
    role            ENUM('admin','operator','viewer') NOT NULL DEFAULT 'viewer',
    active          TINYINT(1) NOT NULL DEFAULT 1,
    failed_logins   INT UNSIGNED NOT NULL DEFAULT 0,
    locked_until    DATETIME NULL,
    last_login_at   DATETIME NULL,
    created_at      DATETIME NOT NULL,
    updated_at      DATETIME NOT NULL,
    UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS password_resets (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NOT NULL,
    token_hash  CHAR(64) NOT NULL,
    expires_at  DATETIME NOT NULL,
    used_at     DATETIME NULL,
    created_at  DATETIME NOT NULL,
    UNIQUE KEY uq_reset_token (token_hash),
    CONSTRAINT fk_reset_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_history (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NULL,
    email       VARCHAR(190) NOT NULL,
    ip_address  VARCHAR(45) NOT NULL,
    user_agent  VARCHAR(255) NULL,
    success     TINYINT(1) NOT NULL,
    reason      VARCHAR(60) NULL,
    created_at  DATETIME NOT NULL,
    KEY idx_login_created (created_at),
    KEY idx_login_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS audit_logs (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NULL,
    user_name   VARCHAR(120) NULL,
    action      VARCHAR(80) NOT NULL,
    entity      VARCHAR(60) NULL,
    entity_id   BIGINT UNSIGNED NULL,
    details     TEXT NULL,
    ip_address  VARCHAR(45) NULL,
    created_at  DATETIME NOT NULL,
    KEY idx_audit_created (created_at),
    KEY idx_audit_entity (entity, entity_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS settings (
    name        VARCHAR(80) NOT NULL PRIMARY KEY,
    value       TEXT NULL,
    updated_at  DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS devices (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name                VARCHAR(120) NOT NULL,
    hostname            VARCHAR(255) NULL,
    ip_address          VARCHAR(45) NULL,
    device_type         VARCHAR(40) NOT NULL DEFAULT 'server',
    location            VARCHAR(120) NULL,
    department          VARCHAR(120) NULL,
    os                  VARCHAR(120) NULL,
    device_group        VARCHAR(80) NULL,
    tags                VARCHAR(255) NULL,
    notes               TEXT NULL,
    status              ENUM('up','down','warning','unknown','paused') NOT NULL DEFAULT 'unknown',
    status_changed_at   DATETIME NULL,
    monitoring_enabled  TINYINT(1) NOT NULL DEFAULT 1,
    last_seen_at        DATETIME NULL,
    created_at          DATETIME NOT NULL,
    updated_at          DATETIME NOT NULL,
    KEY idx_devices_status (status),
    KEY idx_devices_group (device_group)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS checks (
    id                   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    device_id            INT UNSIGNED NOT NULL,
    type                 ENUM('ping','http','tcp','dns','snmp') NOT NULL,
    target               VARCHAR(255) NOT NULL,
    port                 INT UNSIGNED NULL,
    params               TEXT NULL,
    interval_seconds     INT UNSIGNED NOT NULL DEFAULT 60,
    timeout_seconds      INT UNSIGNED NOT NULL DEFAULT 5,
    enabled              TINYINT(1) NOT NULL DEFAULT 1,
    last_status          ENUM('up','down','warning','unknown') NOT NULL DEFAULT 'unknown',
    last_message         VARCHAR(255) NULL,
    last_response_ms     DECIMAL(10,2) NULL,
    last_checked_at      DATETIME NULL,
    next_run_at          DATETIME NULL,
    consecutive_failures INT UNSIGNED NOT NULL DEFAULT 0,
    created_at           DATETIME NOT NULL,
    updated_at           DATETIME NOT NULL,
    KEY idx_checks_next (enabled, next_run_at),
    CONSTRAINT fk_checks_device FOREIGN KEY (device_id) REFERENCES devices(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS check_results (
    id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    check_id     INT UNSIGNED NOT NULL,
    status       ENUM('up','down','warning','unknown') NOT NULL,
    response_ms  DECIMAL(10,2) NULL,
    packet_loss  DECIMAL(5,2) NULL,
    message      VARCHAR(255) NULL,
    created_at   DATETIME NOT NULL,
    KEY idx_results_check_time (check_id, created_at),
    KEY idx_results_created (created_at),
    CONSTRAINT fk_results_check FOREIGN KEY (check_id) REFERENCES checks(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS agents (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    device_id        INT UNSIGNED NOT NULL,
    token_hash       CHAR(64) NOT NULL,
    token_prefix     VARCHAR(12) NOT NULL,
    platform         VARCHAR(20) NULL,
    agent_version    VARCHAR(20) NULL,
    report_interval  INT UNSIGNED NOT NULL DEFAULT 60,
    last_heartbeat_at DATETIME NULL,
    last_ip          VARCHAR(45) NULL,
    revoked_at       DATETIME NULL,
    created_at       DATETIME NOT NULL,
    UNIQUE KEY uq_agent_token (token_hash),
    CONSTRAINT fk_agents_device FOREIGN KEY (device_id) REFERENCES devices(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS metrics (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    device_id       INT UNSIGNED NOT NULL,
    cpu_percent     DECIMAL(5,2) NULL,
    mem_percent     DECIMAL(5,2) NULL,
    mem_total_mb    INT UNSIGNED NULL,
    uptime_seconds  BIGINT UNSIGNED NULL,
    created_at      DATETIME NOT NULL,
    KEY idx_metrics_device_time (device_id, created_at),
    KEY idx_metrics_created (created_at),
    CONSTRAINT fk_metrics_device FOREIGN KEY (device_id) REFERENCES devices(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS device_disks (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    device_id    INT UNSIGNED NOT NULL,
    mount        VARCHAR(120) NOT NULL,
    total_gb     DECIMAL(12,2) NOT NULL,
    used_gb      DECIMAL(12,2) NOT NULL,
    used_percent DECIMAL(5,2) NOT NULL,
    source       VARCHAR(20) NOT NULL DEFAULT 'agent',
    updated_at   DATETIME NOT NULL,
    UNIQUE KEY uq_disk (device_id, mount),
    CONSTRAINT fk_disks_device FOREIGN KEY (device_id) REFERENCES devices(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS device_facts (
    device_id    INT UNSIGNED NOT NULL PRIMARY KEY,
    hostname     VARCHAR(255) NULL,
    os_name      VARCHAR(160) NULL,
    kernel       VARCHAR(160) NULL,
    cpu_cores    INT UNSIGNED NULL,
    updated_at   DATETIME NOT NULL,
    CONSTRAINT fk_facts_device FOREIGN KEY (device_id) REFERENCES devices(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS backup_jobs (
    id                    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    device_id             INT UNSIGNED NOT NULL,
    name                  VARCHAR(120) NOT NULL,
    last_status           ENUM('success','warning','failed','unknown') NOT NULL DEFAULT 'unknown',
    last_message          VARCHAR(255) NULL,
    last_size_mb          DECIMAL(14,2) NULL,
    last_run_at           DATETIME NULL,
    expected_every_hours  INT UNSIGNED NOT NULL DEFAULT 24,
    created_at            DATETIME NOT NULL,
    UNIQUE KEY uq_backup_job (device_id, name),
    CONSTRAINT fk_backup_device FOREIGN KEY (device_id) REFERENCES devices(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS alerts (
    id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    device_id         INT UNSIGNED NULL,
    check_id          INT UNSIGNED NULL,
    dedupe_key        VARCHAR(120) NOT NULL,
    type              VARCHAR(40) NOT NULL,
    severity          ENUM('info','warning','critical') NOT NULL,
    title             VARCHAR(190) NOT NULL,
    message           TEXT NULL,
    status            ENUM('open','acknowledged','resolved') NOT NULL DEFAULT 'open',
    acknowledged_by   INT UNSIGNED NULL,
    acknowledged_at   DATETIME NULL,
    resolved_at       DATETIME NULL,
    escalated_at      DATETIME NULL,
    created_at        DATETIME NOT NULL,
    updated_at        DATETIME NOT NULL,
    KEY idx_alerts_status (status, severity),
    KEY idx_alerts_dedupe (dedupe_key, status),
    KEY idx_alerts_created (created_at),
    CONSTRAINT fk_alerts_device FOREIGN KEY (device_id) REFERENCES devices(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notification_rules (
    id                      INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name                    VARCHAR(120) NOT NULL,
    channel                 ENUM('email','telegram') NOT NULL,
    recipients              VARCHAR(500) NOT NULL,
    min_severity            ENUM('info','warning','critical') NOT NULL DEFAULT 'warning',
    notify_on_resolve       TINYINT(1) NOT NULL DEFAULT 1,
    escalate_after_minutes  INT UNSIGNED NULL,
    escalate_recipients     VARCHAR(500) NULL,
    enabled                 TINYINT(1) NOT NULL DEFAULT 1,
    created_at              DATETIME NOT NULL,
    updated_at              DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notification_log (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    alert_id    INT UNSIGNED NULL,
    channel     VARCHAR(20) NOT NULL,
    recipient   VARCHAR(190) NOT NULL,
    event       VARCHAR(20) NOT NULL,
    success     TINYINT(1) NOT NULL,
    error       VARCHAR(255) NULL,
    created_at  DATETIME NOT NULL,
    KEY idx_notif_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS api_tokens (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id       INT UNSIGNED NOT NULL,
    name          VARCHAR(80) NOT NULL,
    token_hash    CHAR(64) NOT NULL,
    token_prefix  VARCHAR(12) NOT NULL,
    last_used_at  DATETIME NULL,
    revoked_at    DATETIME NULL,
    created_at    DATETIME NOT NULL,
    UNIQUE KEY uq_api_token (token_hash),
    CONSTRAINT fk_api_tokens_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rate_limits (
    bucket        VARCHAR(190) NOT NULL PRIMARY KEY,
    hits          INT UNSIGNED NOT NULL,
    window_start  INT UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
