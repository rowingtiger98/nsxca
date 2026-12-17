CREATE TABLE IF NOT EXISTS nsxca_site_roles (
    ROLE_ID          INT NOT NULL AUTO_INCREMENT,
    ROLE_Contact_ID  INT NOT NULL DEFAULT 0,
    ROLE_Email       VARCHAR(255) NOT NULL,
    ROLE_Name        VARCHAR(128) NULL,
    ROLE_Role        VARCHAR(32)  NOT NULL,
    ROLE_Granted_By  VARCHAR(255) NULL,
    ROLE_Granted_At  DATETIME NOT NULL,
    PRIMARY KEY (ROLE_ID),
    UNIQUE KEY site_role_person (ROLE_Email, ROLE_Role)
) DEFAULT CHARSET = utf8mb4
