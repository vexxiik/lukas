ALTER TABLE reservations ADD CONSTRAINT reservations_active_dates_do_not_overlap
    EXCLUDE USING gist (daterange(start_date, end_date, '[]') WITH &&)
    WHERE (status IN ('pending', 'approved'));

CREATE TABLE reservation_request_limits (
    key text PRIMARY KEY,
    expires_at timestamptz NOT NULL,
    attempts integer NOT NULL CHECK (attempts > 0)
);
CREATE INDEX reservation_request_limits_expiry_idx ON reservation_request_limits (expires_at);
