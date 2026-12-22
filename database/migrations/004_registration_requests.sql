ALTER TABLE users ADD COLUMN registration_pending BOOLEAN NOT NULL DEFAULT 0,
    ADD INDEX pending_teacher_requests (registration_pending, role_id, active, id);

UPDATE users u
SET registration_pending = 1
WHERE u.role_id = 'teacher' AND u.active = 0 AND u.password_hash IS NOT NULL
    AND u.auth_version = 1
    AND NOT EXISTS (
        SELECT 1 FROM audit_logs a
        WHERE a.action IN (CONCAT('save:users:', u.id), CONCAT('save:teachers:', u.id))
    );
