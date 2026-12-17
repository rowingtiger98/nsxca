-- Board member photos (filename in public/assets/img/board_members/).
-- Run once in phpMyAdmin on kirbypar_nsxca.
ALTER TABLE nsxca_board_members ADD COLUMN BOARD_Photo VARCHAR(64) NULL AFTER BOARD_Contact;
