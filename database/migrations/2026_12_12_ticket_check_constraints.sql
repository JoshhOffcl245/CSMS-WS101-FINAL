-- Run once on an existing csms_ws101 database (a fresh install gets these from csms_ws101.sql).
-- Adds database-level CHECK constraints on tickets, so a direct INSERT/UPDATE cannot store a
-- negative cost or a due date earlier than the date received.
-- Needs MariaDB 10.2.1+ or MySQL 8.0.16+; older MySQL versions accept CHECK but do not enforce it.

-- 1) Run this first. If it returns rows, fix them by hand before step 2: the ALTER below checks
--    every existing row and stops with "CONSTRAINT ... failed" without changing any data.
SELECT id, ticket_code, total_cost, date_received, due_date
FROM tickets
WHERE total_cost < 0 OR (due_date IS NOT NULL AND due_date < date_received);

-- 2) Add the constraints. Running it a second time fails with a duplicate-name error instead of
--    adding a second copy.
ALTER TABLE tickets
    ADD CONSTRAINT chk_tickets_cost CHECK (total_cost IS NULL OR total_cost >= 0),
    ADD CONSTRAINT chk_tickets_due  CHECK (due_date IS NULL OR due_date >= date_received);

-- Rollback (MariaDB, MySQL 8.0.19+):
-- ALTER TABLE tickets DROP CONSTRAINT chk_tickets_cost, DROP CONSTRAINT chk_tickets_due;
