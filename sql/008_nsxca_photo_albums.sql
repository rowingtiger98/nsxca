-- Members' photo albums. The site creates these tables itself the first time
-- the album pages are used (src/Repositories/AlbumPhotos.php); run this by hand
-- only if the database user can't create tables.

CREATE TABLE IF NOT EXISTS nsxca_album_photos (
    PHOTO_ID          INT NOT NULL AUTO_INCREMENT,
    PHOTO_Contact_ID  INT NOT NULL,                       -- Wild Apricot contact id of the owner
    PHOTO_File        VARCHAR(64) NOT NULL,               -- random name in Photos/Users/<contact id>/
    PHOTO_Width       INT NOT NULL DEFAULT 0,
    PHOTO_Height      INT NOT NULL DEFAULT 0,
    PHOTO_Bytes       INT NOT NULL DEFAULT 0,             -- photo + thumbnail on disk
    PHOTO_Caption     VARCHAR(300) NOT NULL DEFAULT '',
    PHOTO_Status      VARCHAR(16) NOT NULL DEFAULT 'private',   -- private, pending, approved, denied
    PHOTO_Uploaded_At DATETIME NOT NULL,
    PHOTO_Reviewed_By VARCHAR(255) NULL,
    PHOTO_Reviewed_At DATETIME NULL,
    PHOTO_Review_Note VARCHAR(300) NULL,
    PRIMARY KEY (PHOTO_ID),
    KEY album_owner (PHOTO_Contact_ID),
    KEY album_status (PHOTO_Status)
) DEFAULT CHARSET = utf8mb4;

CREATE TABLE IF NOT EXISTS nsxca_album_owners (
    OWNER_Contact_ID    INT NOT NULL PRIMARY KEY,
    OWNER_Name          VARCHAR(128) NOT NULL DEFAULT '',   -- credit shown under shared photos
    OWNER_Email         VARCHAR(255) NOT NULL DEFAULT '',
    OWNER_Quota_MB      INT NULL,                           -- NULL = the site default (config albums.quota_mb)
    OWNER_Request_MB    INT NULL,                           -- open request for a bigger allowance
    OWNER_Request_Note  VARCHAR(500) NULL,
    OWNER_Requested_At  DATETIME NULL,
    OWNER_Decided_By    VARCHAR(255) NULL,
    OWNER_Decided_At    DATETIME NULL,
    OWNER_Decision_Note VARCHAR(300) NULL
) DEFAULT CHARSET = utf8mb4;
