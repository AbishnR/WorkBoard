USE job_board;

ALTER TABLE applications
  MODIFY COLUMN status ENUM('pending', 'hired', 'rejected') NOT NULL DEFAULT 'pending',
  ADD COLUMN applicant_hidden TINYINT(1) NOT NULL DEFAULT 0;

ALTER TABLE jobs
  MODIFY COLUMN status ENUM('open', 'filled', 'removed') NOT NULL DEFAULT 'open';
