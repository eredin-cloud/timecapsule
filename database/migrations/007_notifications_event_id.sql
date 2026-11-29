BEGIN;

ALTER TABLE notifications ADD COLUMN IF NOT EXISTS event_id VARCHAR(255);
CREATE UNIQUE INDEX IF NOT EXISTS notifications_event_id_uidx ON notifications (event_id);

COMMIT;
