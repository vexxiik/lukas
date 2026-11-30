-- Run as the database owner after creating the SQL role terra_app with LOGIN and
-- a password supplied through secure input. This role must have no memberships.
REVOKE CREATE ON SCHEMA public FROM PUBLIC;
REVOKE TEMPORARY ON DATABASE terracomplex FROM PUBLIC;
GRANT CONNECT ON DATABASE terracomplex TO terra_app;
GRANT USAGE ON SCHEMA public TO terra_app;
GRANT SELECT, INSERT, DELETE ON public.reservations TO terra_app;
GRANT UPDATE (status, verification_token) ON public.reservations TO terra_app;
GRANT USAGE ON SEQUENCE public.reservations_id_seq TO terra_app;
GRANT SELECT, INSERT, UPDATE, DELETE ON public.reservation_request_limits TO terra_app;
ALTER ROLE terra_app SET statement_timeout = '5s';
ALTER ROLE terra_app SET lock_timeout = '3s';
