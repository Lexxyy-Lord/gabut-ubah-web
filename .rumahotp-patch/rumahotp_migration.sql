-- Jalankan sekali pada database website lama sebelum menggunakan integrasi RumahOTP.
-- Backup database terlebih dahulu.

ALTER TABLE `orders_turbootp`
  MODIFY `order_id` VARCHAR(100) NULL,
  MODIFY `sms` TEXT NULL,
  ADD COLUMN IF NOT EXISTS `operator_name` VARCHAR(100) NULL AFTER `service_name`,
  ADD COLUMN IF NOT EXISTS `country` VARCHAR(100) NULL AFTER `operator_name`,
  ENGINE=InnoDB;

ALTER TABLE `services_turbootp`
  ADD COLUMN IF NOT EXISTS `stock` INT(11) NOT NULL DEFAULT 0 AFTER `profit`,
  ADD COLUMN IF NOT EXISTS `number_id` VARCHAR(100) NULL AFTER `stock`,
  ADD COLUMN IF NOT EXISTS `provider_id` VARCHAR(100) NULL AFTER `number_id`,
  ADD COLUMN IF NOT EXISTS `operator_id` VARCHAR(100) NULL AFTER `provider_id`,
  ADD COLUMN IF NOT EXISTS `country_name` VARCHAR(100) NULL AFTER `operator_id`,
  ENGINE=InnoDB;

ALTER TABLE `riwayat_saldo` ENGINE=InnoDB;
ALTER TABLE `user` ENGINE=InnoDB;
