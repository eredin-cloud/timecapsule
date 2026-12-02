"""Open due capsules and return the events for Lambda's SNS destination."""

import logging
import os
from contextlib import closing, suppress

import pg8000.dbapi


logger = logging.getLogger(__name__)
logger.setLevel(logging.INFO)

# Keep each invocation record comfortably below the SNS message size limit.
OPEN_BATCH_SIZE = 500
OPEN_DUE_CAPSULES = """
    WITH due AS (
        SELECT id
          FROM capsules
         WHERE opened_at IS NULL
           AND open_at <= statement_timestamp() AT TIME ZONE 'UTC'
         ORDER BY open_at, id
         LIMIT %s
         FOR UPDATE SKIP LOCKED
    ), opened AS (
        UPDATE capsules AS c
           SET opened_at = statement_timestamp() AT TIME ZONE 'UTC'
          FROM due
         WHERE c.id = due.id
        RETURNING c.id, c.user_id, c.title, c.recipient_email, c.opened_at
    ), notifications_written AS (
        INSERT INTO notifications (capsule_id, user_id, recipient, message, event_id)
        SELECT c.id, c.user_id, COALESCE(c.recipient_email, u.email),
               'Your capsule "' || c.title || '" is now open.',
               'capsule.opened:' || c.id
          FROM opened AS c
          JOIN users AS u ON u.id = c.user_id
        ON CONFLICT (event_id) DO NOTHING
    )
    SELECT id, opened_at FROM opened ORDER BY id
"""


def connect_db():
    return pg8000.dbapi.connect(
        host=os.environ["DB_HOST"],
        port=int(os.environ.get("DB_PORT", "5432")),
        database=os.environ["DB_NAME"],
        user=os.environ["DB_USER"],
        password=os.environ["DB_PASSWORD"],
        ssl_context=True,
        timeout=5,
        application_name="timecapsule-dev-opener",
    )


def lambda_handler(event, context):
    connection = connect_db()
    try:
        with closing(connection.cursor()) as cursor:
            cursor.execute("SET LOCAL statement_timeout = '5s'")
            cursor.execute(OPEN_DUE_CAPSULES, (OPEN_BATCH_SIZE,))
            opened = [
                {
                    "schema_version": 1,
                    "event_type": "capsule.opened",
                    "event_id": f"capsule.opened:{capsule_id}",
                    "capsule_id": capsule_id,
                    "occurred_at": opened_at.isoformat(timespec="microseconds") + "Z",
                }
                for capsule_id, opened_at in cursor.fetchall()
            ]
        connection.commit()
    finally:
        # A socket error during close must not hide an already committed result.
        with suppress(pg8000.dbapi.Error, OSError):
            connection.close()

    logger.info("capsules_opened count=%d", len(opened))
    return {"event_type": "capsule.opened", "opened_count": len(opened), "opened_capsules": opened}
