-- Revupix media diagnostics, 3 December 2026.
-- READ ONLY: this file does not repair PHP code, install FFprobe,
-- reset jobs, change credentials, or modify any table or row.
-- Run in phpMyAdmin after selecting the existing database.
USE `u328475485_watermark`;

SELECT DATABASE() AS selected_database, VERSION() AS database_server_version;

-- Expected: waiting_allowance and 123. Function syntax works on this MariaDB setup.
SELECT
    JSON_UNQUOTE(JSON_EXTRACT('{"stage":"waiting_allowance","next_check":123}', '$.stage')) AS stage_check,
    CAST(JSON_UNQUOTE(JSON_EXTRACT('{"stage":"waiting_allowance","next_check":123}', '$.next_check')) AS UNSIGNED) AS next_check_value;

-- Inspect state before deciding whether a file needs resume or processing retry.
-- The database row alone cannot prove that an on-disk .part file still exists.
SELECT
    id,
    batch_id,
    status,
    kind,
    expected_bytes,
    source_bytes,
    progress,
    error
FROM `media`
ORDER BY id DESC
LIMIT 10;
