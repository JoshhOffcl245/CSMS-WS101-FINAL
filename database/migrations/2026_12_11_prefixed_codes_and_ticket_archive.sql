-- Run once on an existing csms_ws101 database (a fresh install gets all of this from csms_ws101.sql).
-- 1) Display codes T-/C-/D-/S-/U- stored like the existing tickets.ticket_code.
-- 2) Ticket archiving (soft delete) replaces hard delete.

ALTER TABLE users     ADD COLUMN user_code     VARCHAR(20) NULL UNIQUE AFTER id;
ALTER TABLE customers ADD COLUMN customer_code VARCHAR(20) NULL UNIQUE AFTER id;
ALTER TABLE devices   ADD COLUMN device_code   VARCHAR(20) NULL UNIQUE AFTER id;
ALTER TABLE services  ADD COLUMN service_code  VARCHAR(20) NULL UNIQUE AFTER id;

-- Prefix + id padded to 3 digits. IF() keeps ids past 999 whole, because LPAD alone would cut them.
UPDATE users     SET user_code     = CONCAT('U-', IF(id < 1000, LPAD(id, 3, '0'), id));
UPDATE customers SET customer_code = CONCAT('C-', IF(id < 1000, LPAD(id, 3, '0'), id));
UPDATE devices   SET device_code   = CONCAT('D-', IF(id < 1000, LPAD(id, 3, '0'), id));
UPDATE services  SET service_code  = CONCAT('S-', IF(id < 1000, LPAD(id, 3, '0'), id));
UPDATE tickets   SET ticket_code   = CONCAT('T-', IF(id < 1000, LPAD(id, 3, '0'), id));

ALTER TABLE tickets
    ADD COLUMN archived_at DATETIME NULL DEFAULT NULL,
    ADD COLUMN archived_by INT UNSIGNED NULL DEFAULT NULL,
    ADD INDEX idx_tickets_archived_at (archived_at),
    ADD CONSTRAINT fk_tickets_archived_by FOREIGN KEY (archived_by)
        REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE;
