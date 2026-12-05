-- Business-rule triggers. Run after the demo data is loaded.
-- (In phpMyAdmin, import this file as-is: the DELIMITER lines are understood.)

DELIMITER $$

-- Audit logs are append-only: nobody (including Super Admin) can edit or delete them.
CREATE TRIGGER audit_logs_no_update BEFORE UPDATE ON audit_logs FOR EACH ROW
BEGIN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_logs is append-only';
END$$

CREATE TRIGGER audit_logs_no_delete BEFORE DELETE ON audit_logs FOR EACH ROW
BEGIN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_logs is append-only';
END$$

-- Inventory separation: a variant may only be stored in the ledger that matches its item type.
CREATE TRIGGER finished_inventory_ledger BEFORE INSERT ON finished_product_inventory FOR EACH ROW
BEGIN
  IF (SELECT i.item_type FROM item_variants v JOIN items i ON i.item_id = v.item_id WHERE v.variant_id = NEW.variant_id) <> 'finished_product' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Only finished products can be stored in finished_product_inventory';
  END IF;
END$$

CREATE TRIGGER raw_inventory_ledger BEFORE INSERT ON raw_material_inventory FOR EACH ROW
BEGIN
  IF (SELECT i.item_type FROM item_variants v JOIN items i ON i.item_id = v.item_id WHERE v.variant_id = NEW.variant_id) <> 'raw_material' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Only raw materials can be stored in raw_material_inventory';
  END IF;
END$$

DELIMITER ;
