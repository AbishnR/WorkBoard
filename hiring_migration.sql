USE job_board;

ALTER TABLE jobs
  ADD COLUMN status ENUM('open', 'filled') NOT NULL DEFAULT 'open';

ALTER TABLE applications
  ADD COLUMN status ENUM('pending', 'hired') NOT NULL DEFAULT 'pending',
  ADD COLUMN employer_message TEXT NULL;
