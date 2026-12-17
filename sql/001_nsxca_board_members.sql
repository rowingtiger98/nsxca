-- Board members (admin: /admin/board). Matches the table already created in
-- kirbypar_nsxca; safe to run again (does nothing if it exists).
CREATE TABLE IF NOT EXISTS nsxca_board_members (
    BOARD_ID      INT(3) NOT NULL AUTO_INCREMENT,
    BOARD_Name    VARCHAR(48)  NULL,
    BOARD_Title   VARCHAR(48)  NULL,
    BOARD_Contact VARCHAR(128) NULL,
    PRIMARY KEY (BOARD_ID)
) DEFAULT CHARSET = utf8mb4;
