-- SMV-073: read-only MySQL/MariaDB inventory for an isolated restored Laravel DB.
-- No source/production connection. Contains no cleanup, repair or persistence logic.
-- Run before and after forward migrations; keep output private.
-- Generated SELECT statements must be saved and executed separately (see runbook).
-- They include every existing table, FK and ordinary column-based unique index.
-- Review expression/prefix indexes and polymorphic/JSON references separately.

SET SESSION group_concat_max_len = 1048576;
SET @smv_073_as_of = COALESCE(@smv_073_as_of, UTC_TIMESTAMP());
START TRANSACTION READ ONLY;

SELECT UTC_TIMESTAMP() AS observed_at_utc, DATABASE() AS database_name,
       VERSION() AS server_version, @@sql_mode AS sql_mode,
       @@session.time_zone AS session_timezone, @smv_073_as_of AS eligibility_time_utc;

SELECT migration, batch FROM migrations ORDER BY migration;

SELECT TABLE_NAME, ENGINE, TABLE_COLLATION
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'
ORDER BY TABLE_NAME;

SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME, SUB_PART
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE()
ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX;

SELECT TABLE_NAME, CONSTRAINT_NAME, COLUMN_NAME,
       REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME, ORDINAL_POSITION
FROM information_schema.KEY_COLUMN_USAGE
WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL
ORDER BY TABLE_NAME, CONSTRAINT_NAME, ORDINAL_POSITION;

-- Compare at the same frozen eligibility timestamp. These scopes include the
-- Company boundary as well as Vacancy lifecycle and both soft-delete checks.
SELECT COUNT(*) AS public_vacancies
FROM vacancies v JOIN companies c ON c.id = v.company_id
WHERE v.deleted_at IS NULL AND c.deleted_at IS NULL
  AND c.status = 'active' AND v.status = 'published' AND v.is_filled = 0
  AND (v.published_at IS NULL OR v.published_at <= @smv_073_as_of)
  AND (v.deadline_at IS NULL OR v.deadline_at >= @smv_073_as_of)
  AND (v.expires_at IS NULL OR v.expires_at >= @smv_073_as_of);

SELECT import_source_id, COUNT(*) AS records,
       SUM(source_reference IS NULL OR source_reference = '') AS missing_references
FROM vacancies
WHERE import_source_id IS NOT NULL
GROUP BY import_source_id ORDER BY import_source_id;

-- Aggregate diagnostics, not permission to repair historical financial records.
-- Omit orders.channel here: the documented pre-December baseline lacks it.
SELECT status, currency, COUNT(*) AS records,
       SUM(subtotal_cents) AS subtotal_cents, SUM(vat_cents) AS vat_cents,
       SUM(total_cents) AS total_cents
FROM orders
GROUP BY status, currency ORDER BY status, currency;

SELECT provider, status, currency, COUNT(*) AS records,
       SUM(amount_cents) AS amount_cents
FROM payments
GROUP BY provider, status, currency ORDER BY provider, status, currency;

SELECT COUNT(*) AS credit_ownership_or_link_mismatches
FROM placement_credits c
LEFT JOIN orders o ON o.id = c.order_id
LEFT JOIN order_items i ON i.id = c.order_item_id
LEFT JOIN vacancies v ON v.id = c.vacancy_id
WHERE o.id IS NULL OR i.id IS NULL OR i.order_id <> c.order_id
   OR NOT (o.company_id <=> c.company_id)
   OR (c.vacancy_id IS NOT NULL AND
       (v.id IS NULL OR NOT (v.company_id <=> c.company_id)));

SELECT type, status, COUNT(*) AS intents
FROM commercial_notification_outbox
GROUP BY type, status ORDER BY type, status;

SELECT queue, COUNT(*) AS jobs,
       SUM(reserved_at IS NOT NULL) AS reserved_jobs
FROM jobs GROUP BY queue ORDER BY queue;

-- Generated queries: exact counts, including soft-deleted records.
SELECT CONCAT('SELECT ', QUOTE(CONCAT('count:', TABLE_NAME)),
              ' AS check_name, COUNT(*) AS result FROM `',
              REPLACE(TABLE_NAME, '`', '``'), '`;') AS generated_sql
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'
ORDER BY TABLE_NAME;

-- Generated queries: all FK orphan counts, including composite FKs.
-- A nullable component exempts that row from MySQL FK matching.
SELECT CONCAT(
    'SELECT ', QUOTE(CONCAT('fk:', k.TABLE_NAME, ':', k.CONSTRAINT_NAME)),
    ' AS check_name, COUNT(*) AS result FROM `',
    REPLACE(k.TABLE_NAME, '`', '``'), '` c WHERE ',
    GROUP_CONCAT(CONCAT('c.`', REPLACE(k.COLUMN_NAME, '`', '``'), '` IS NOT NULL')
                 ORDER BY k.ORDINAL_POSITION SEPARATOR ' AND '),
    ' AND NOT EXISTS (SELECT 1 FROM `',
    REPLACE(k.REFERENCED_TABLE_SCHEMA, '`', '``'), '`.`',
    REPLACE(k.REFERENCED_TABLE_NAME, '`', '``'), '` p WHERE ',
    GROUP_CONCAT(CONCAT('p.`', REPLACE(k.REFERENCED_COLUMN_NAME, '`', '``'),
                        '` = c.`', REPLACE(k.COLUMN_NAME, '`', '``'), '`')
                 ORDER BY k.ORDINAL_POSITION SEPARATOR ' AND '), ');'
) AS generated_sql
FROM information_schema.KEY_COLUMN_USAGE k
WHERE k.TABLE_SCHEMA = DATABASE() AND k.REFERENCED_TABLE_NAME IS NOT NULL
GROUP BY k.TABLE_NAME, k.CONSTRAINT_NAME,
         k.REFERENCED_TABLE_SCHEMA, k.REFERENCED_TABLE_NAME
ORDER BY k.TABLE_NAME, k.CONSTRAINT_NAME;

-- Generated queries: duplicate groups under existing non-prefix column indexes.
-- Compare the index inventory to reviewed migrations too: a missing unique index
-- cannot prove its own absence of duplicates. Required domain checks follow below.
SELECT CONCAT(
    'SELECT ', QUOTE(CONCAT('unique:', s.TABLE_NAME, ':', s.INDEX_NAME)),
    ' AS check_name, COUNT(*) AS result FROM (SELECT 1 FROM `',
    REPLACE(s.TABLE_NAME, '`', '``'), '` WHERE ',
    GROUP_CONCAT(CONCAT('`', REPLACE(s.COLUMN_NAME, '`', '``'), '` IS NOT NULL')
                 ORDER BY s.SEQ_IN_INDEX SEPARATOR ' AND '),
    ' GROUP BY ',
    GROUP_CONCAT(CONCAT('`', REPLACE(s.COLUMN_NAME, '`', '``'), '`')
                 ORDER BY s.SEQ_IN_INDEX SEPARATOR ', '),
    ' HAVING COUNT(*) > 1) duplicate_groups;'
) AS generated_sql
FROM information_schema.STATISTICS s
WHERE s.TABLE_SCHEMA = DATABASE() AND s.NON_UNIQUE = 0
GROUP BY s.TABLE_NAME, s.INDEX_NAME
HAVING SUM(s.COLUMN_NAME IS NULL OR s.SUB_PART IS NOT NULL) = 0
ORDER BY s.TABLE_NAME, s.INDEX_NAME;

SELECT COUNT(*) AS duplicate_import_identity_groups
FROM (
    SELECT 1 FROM vacancies
    WHERE import_source_id IS NOT NULL AND source_reference IS NOT NULL
    GROUP BY import_source_id, source_reference HAVING COUNT(*) > 1
) duplicate_groups;

SELECT COUNT(*) AS duplicate_credit_grant_groups
FROM (
    SELECT 1 FROM placement_credits
    GROUP BY order_item_id, grant_sequence HAVING COUNT(*) > 1
) duplicate_groups;

SELECT COUNT(*) AS duplicate_allocated_vacancy_groups
FROM (
    SELECT 1 FROM placement_credits WHERE vacancy_id IS NOT NULL
    GROUP BY vacancy_id HAVING COUNT(*) > 1
) duplicate_groups;

SELECT COUNT(*) AS duplicate_outbox_logical_keys
FROM (
    SELECT 1 FROM commercial_notification_outbox
    GROUP BY logical_key HAVING COUNT(*) > 1
) duplicate_groups;

COMMIT;
