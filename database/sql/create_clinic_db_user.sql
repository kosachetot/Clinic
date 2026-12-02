-- Dedicated, least-privilege database account for the Clinic system. See DEPLOY.md.
--
-- Run once as a MySQL administrator on the database server, after replacing:
--   <app-server-ip>        IP address of the machine that runs the Clinic backend
--   <strong-password>      a long random password (also put it in the backend .env)
--   <live-hris-database>   the HRIS database name used on the server
--
-- The account can only:
--   * read and write the clinic_db database
--   * READ the five HRIS tables the Clinic system needs (it can never change HRIS)

CREATE USER IF NOT EXISTS 'clinic_app'@'<app-server-ip>' IDENTIFIED BY '<strong-password>';

-- Clinic data (records, audit trail, login tokens, migrations)
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES
    ON `clinic_db`.* TO 'clinic_app'@'<app-server-ip>';

-- HRIS: read only, and only these tables
GRANT SELECT ON `<live-hris-database>`.`users`      TO 'clinic_app'@'<app-server-ip>';
GRANT SELECT ON `<live-hris-database>`.`hris_main`  TO 'clinic_app'@'<app-server-ip>';
GRANT SELECT ON `<live-hris-database>`.`hr_infos`   TO 'clinic_app'@'<app-server-ip>';
GRANT SELECT ON `<live-hris-database>`.`positions`  TO 'clinic_app'@'<app-server-ip>';
GRANT SELECT ON `<live-hris-database>`.`divisions`  TO 'clinic_app'@'<app-server-ip>';

FLUSH PRIVILEGES;

-- Check: should list only the grants above
SHOW GRANTS FOR 'clinic_app'@'<app-server-ip>';
