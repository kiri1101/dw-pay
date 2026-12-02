CREATE ROLE app_owner LOGIN CREATEDB PASSWORD 'local-only';
CREATE ROLE app_user LOGIN PASSWORD 'local-only';

ALTER ROLE app_owner SET timezone = 'UTC';
ALTER ROLE app_user SET timezone = 'UTC';

CREATE DATABASE digitwace_test OWNER app_owner;

ALTER DATABASE digitwace OWNER TO app_owner;
ALTER SCHEMA public OWNER TO app_owner;

GRANT CONNECT ON DATABASE digitwace TO app_user;
GRANT USAGE ON SCHEMA public TO app_user;

ALTER DEFAULT PRIVILEGES FOR ROLE app_owner IN SCHEMA public
  GRANT SELECT, INSERT, UPDATE ON TABLES TO app_user;
ALTER DEFAULT PRIVILEGES FOR ROLE app_owner IN SCHEMA public
  GRANT USAGE, SELECT ON SEQUENCES TO app_user;
