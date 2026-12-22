<?php
function enqueueNotice(string $kind, array $ids): void
{
    if (setting('email_notices', 'off') !== 'on') {
        return;
    }
    foreach ($ids as $id) {
        query('INSERT INTO email_queue(user_id,kind) VALUES(?,?)', [$id, $kind]);
    }
}
function deliverQueue(int $limit = 100): void
{
    for ($i = 0; $i < $limit; $i++) {
        $worked = transaction(function () {
            $r = query(
                'SELECT q.id,q.kind,q.attempts,u.id user_id,u.email,u.active FROM email_queue q JOIN users u ON u.id=q.user_id WHERE q.available_at<=NOW() AND q.attempts<5 ORDER BY q.id LIMIT 1 FOR UPDATE SKIP LOCKED',
            )->fetch();
            if (!$r) {
                return false;
            }
            if (!$r['active'] || sendMail(['id' => $r['user_id'], 'email' => $r['email']], $r['kind'])) {
                query('DELETE FROM email_queue WHERE id=?', [$r['id']]);
            } else {
                query(
                    'UPDATE email_queue SET attempts=attempts+1,available_at=NOW()+INTERVAL 15 MINUTE WHERE id=?',
                    [$r['id']],
                );
            }
            return true;
        });
        if (!$worked) {
            break;
        }
    }
}
function reminderJob(): void
{
    if (setting('reminders', 'on') !== 'on') {
        return;
    }
    $ids = query(
        "SELECT DISTINCT a.teacher_id FROM lessons l JOIN teacher_assignments a ON a.id=l.assignment_id JOIN attendance r ON r.lesson_id=l.id JOIN users u ON a.teacher_id=u.id WHERE u.active=1 AND l.day=CURRENT_DATE AND r.status='unrecorded'",
    )->fetchAll(PDO::FETCH_COLUMN);
    foreach ($ids as $id) {
        transaction(function () use ($id) {
            if (query('INSERT IGNORE INTO reminder_runs VALUES(?,CURRENT_DATE)', [$id])->rowCount()) {
                notifyUsers('incomplete', '', [$id]);
            }
        });
    }
}
