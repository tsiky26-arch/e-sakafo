ALTER TABLE users
ADD COLUMN failed_attempts INTEGER NOT NULL DEFAULT 0 CHECK (failed_attempts >= 0);

ALTER TABLE users
ADD COLUMN locked_until TEXT;
