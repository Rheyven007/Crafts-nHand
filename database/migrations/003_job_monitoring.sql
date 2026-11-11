CREATE TABLE IF NOT EXISTS job_status (
 name VARCHAR(40) PRIMARY KEY, status VARCHAR(20) NOT NULL, last_started DATETIME NULL,
 last_finished DATETIME NULL, last_success DATETIME NULL, error_code VARCHAR(80) NULL
) ENGINE=InnoDB;
ALTER TABLE events ADD CONSTRAINT fk_events_return FOREIGN KEY(return_id) REFERENCES returns(id);
ALTER TABLE positions ADD CONSTRAINT fk_positions_return FOREIGN KEY(return_id) REFERENCES returns(id);
