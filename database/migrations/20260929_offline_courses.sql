-- DigiSkil offline course support
-- Safe to run more than once. The application also creates these tables lazily
-- when the configured database user has CREATE TABLE privileges.

CREATE TABLE IF NOT EXISTS offline_course_requests (
    request_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    module_id INT NOT NULL,
    learner_id INT NOT NULL,
    status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_at DATETIME NULL,
    reviewed_by INT NULL,
    reviewer_note VARCHAR(500) NULL,
    UNIQUE KEY uq_offline_request_module_learner (module_id, learner_id),
    KEY idx_offline_request_status (status),
    KEY idx_offline_request_learner (learner_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS offline_sync_events (
    sync_uuid VARCHAR(64) NOT NULL PRIMARY KEY,
    learner_id INT NOT NULL,
    module_id INT NOT NULL,
    event_type VARCHAR(32) NOT NULL,
    payload_json MEDIUMTEXT NOT NULL,
    result_json MEDIUMTEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    synced_at DATETIME NULL,
    KEY idx_offline_sync_learner (learner_id),
    KEY idx_offline_sync_module (module_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
