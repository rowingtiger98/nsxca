-- Regional reps are board members: the region links to the board record, and
-- the rep's bio lives on the board member. Already run on the server; kept so
-- the schema can be recreated.
ALTER TABLE nsxca_board_members ADD COLUMN BOARD_Bio MEDIUMTEXT NULL;
ALTER TABLE nsxca_regions ADD COLUMN REGION_Board_ID INT NULL;

-- No longer used by the site (the rep's details come from the board member).
-- Optional clean-up:
-- ALTER TABLE nsxca_regions
--     DROP COLUMN REGION_Representative,
--     DROP COLUMN REGION_Contact_Email,
--     DROP COLUMN REGION_Rep_Description,
--     DROP COLUMN REGION_Rep_Picture;
