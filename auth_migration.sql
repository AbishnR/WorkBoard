USE job_board;

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(254) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('employer', 'applicant') NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB;

ALTER TABLE jobs
  ADD COLUMN employer_id INT UNSIGNED NULL AFTER id,
  ADD KEY idx_jobs_employer_id (employer_id),
  ADD CONSTRAINT fk_jobs_employer
    FOREIGN KEY (employer_id) REFERENCES users (id)
    ON DELETE SET NULL;

ALTER TABLE applications
  ADD COLUMN applicant_id INT UNSIGNED NULL AFTER job_id,
  ADD KEY idx_applications_applicant_id (applicant_id),
  ADD CONSTRAINT fk_applications_applicant
    FOREIGN KEY (applicant_id) REFERENCES users (id)
    ON DELETE SET NULL;
