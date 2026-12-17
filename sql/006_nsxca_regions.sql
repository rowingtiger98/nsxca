-- nsxca_regions as the site uses it (already created on the server; kept so the
-- schema can be recreated). Rows are added from Admin > Regions > "Create the
-- regions" the first time, using the regions the site already shows.
--   REGION_States     comma-separated, e.g. "WA, OR, ID"
--   REGION_Image      banner filename (uploaded to public/assets/img/regions)
--   REGION_Board_ID   the representative: nsxca_board_members.BOARD_ID. Their name,
--                     email (BOARD_Contact), photo and bio come from the board record.
CREATE TABLE IF NOT EXISTS nsxca_regions (
    REGION_ID          INT(3) NOT NULL AUTO_INCREMENT,
    REGION_Name        VARCHAR(64)  NULL,
    REGION_States      VARCHAR(256) NULL,
    REGION_Description MEDIUMTEXT   NULL,
    REGION_Image       VARCHAR(128) NULL,
    REGION_Board_ID    INT NULL,
    PRIMARY KEY (REGION_ID)
) DEFAULT CHARSET = utf8mb4;
