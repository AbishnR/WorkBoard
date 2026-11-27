USE job_board;

ALTER TABLE applications
  ADD COLUMN resume_file VARCHAR(68) NULL;
