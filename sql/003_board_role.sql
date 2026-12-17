-- About page section for each board member. Already added on the server;
-- kept here so the schema can be recreated. Values are exactly one of:
--   'Elected Officers', 'Regional Representatives', 'Appointed Positions'
-- NULL/empty = unclassified (not shown on the About page).
-- If your column is shorter than 24 characters, widen it with:
--   ALTER TABLE nsxca_board_members MODIFY BOARD_Role VARCHAR(32) NULL;
ALTER TABLE nsxca_board_members ADD COLUMN BOARD_Role VARCHAR(32) NULL;
