-- Amiel's Library Management System — initial schema
-- Compatible with MariaDB 10.4+ and MySQL 8.0+. InnoDB, utf8mb4.
-- Money is DECIMAL(10,2); application arithmetic is done in integer cents.

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- =========================================================
-- USERS & AUTHENTICATION
-- =========================================================
CREATE TABLE departments (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name          VARCHAR(120) NOT NULL,
  code          VARCHAR(20)  NOT NULL,
  is_active     TINYINT(1) NOT NULL DEFAULT 1,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_departments_code (code),
  UNIQUE KEY uq_departments_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE borrower_categories (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code          VARCHAR(20) NOT NULL,
  name          VARCHAR(80) NOT NULL,
  description   VARCHAR(255) NULL,
  UNIQUE KEY uq_borrower_categories_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE users (
  id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  role               ENUM('student','staff') NOT NULL DEFAULT 'student',
  is_admin           TINYINT(1) NOT NULL DEFAULT 0,          -- staff with full administrative rights
  username           VARCHAR(50)  NOT NULL,
  email              VARCHAR(190) NOT NULL,
  password_hash      VARCHAR(255) NOT NULL,
  first_name         VARCHAR(80)  NOT NULL,
  middle_name        VARCHAR(80)  NULL,
  last_name          VARCHAR(80)  NOT NULL,
  contact_number     VARCHAR(30)  NULL,
  status             ENUM('pending','active','suspended','archived') NOT NULL DEFAULT 'pending',
  status_reason      VARCHAR(255) NULL,
  email_verified_at  DATETIME NULL,
  last_login_at      DATETIME NULL,
  last_login_ip      VARCHAR(45) NULL,
  created_by         INT UNSIGNED NULL,
  created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  archived_at        DATETIME NULL,
  UNIQUE KEY uq_users_username (username),
  UNIQUE KEY uq_users_email (email),
  KEY ix_users_role_status (role, status),
  KEY ix_users_name (last_name, first_name),
  CONSTRAINT fk_users_created_by FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE student_profiles (
  user_id              INT UNSIGNED PRIMARY KEY,
  student_no           VARCHAR(30) NOT NULL,
  department_id        INT UNSIGNED NULL,
  course               VARCHAR(120) NULL,
  year_level           TINYINT UNSIGNED NULL,
  borrower_category_id INT UNSIGNED NOT NULL,
  UNIQUE KEY uq_student_profiles_no (student_no),
  KEY ix_student_profiles_dept (department_id, year_level),
  CONSTRAINT fk_sp_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_sp_dept FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL,
  CONSTRAINT fk_sp_cat  FOREIGN KEY (borrower_category_id) REFERENCES borrower_categories(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE librarian_profiles (
  user_id        INT UNSIGNED PRIMARY KEY,
  employee_no    VARCHAR(30) NOT NULL,
  position       VARCHAR(80) NULL,
  UNIQUE KEY uq_librarian_profiles_no (employee_no),
  CONSTRAINT fk_lp_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE email_verifications (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NOT NULL,
  token_hash  CHAR(64) NOT NULL,
  expires_at  DATETIME NOT NULL,
  used_at     DATETIME NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_ev_token (token_hash),
  CONSTRAINT fk_ev_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE password_reset_tokens (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NOT NULL,
  token_hash  CHAR(64) NOT NULL,
  expires_at  DATETIME NOT NULL,
  used_at     DATETIME NULL,
  ip_address  VARCHAR(45) NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_prt_token (token_hash),
  KEY ix_prt_user (user_id),
  CONSTRAINT fk_prt_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE remember_tokens (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id         INT UNSIGNED NOT NULL,
  selector        CHAR(24) NOT NULL,
  validator_hash  CHAR(64) NOT NULL,
  expires_at      DATETIME NOT NULL,
  user_agent      VARCHAR(255) NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_rt_selector (selector),
  CONSTRAINT fk_rt_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE login_attempts (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  identifier  VARCHAR(190) NOT NULL,
  ip_address  VARCHAR(45) NOT NULL,
  success     TINYINT(1) NOT NULL DEFAULT 0,
  attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_la_ident (identifier, attempted_at),
  KEY ix_la_ip (ip_address, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE notifications (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NOT NULL,
  type        VARCHAR(50) NOT NULL,
  title       VARCHAR(190) NOT NULL,
  message     TEXT NOT NULL,
  link        VARCHAR(255) NULL,
  dedupe_key  VARCHAR(190) NULL,
  read_at     DATETIME NULL,
  emailed_at  DATETIME NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_notifications_dedupe (dedupe_key),
  KEY ix_notifications_user (user_id, read_at, created_at),
  CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE notification_preferences (
  user_id     INT UNSIGNED NOT NULL,
  type        VARCHAR(50) NOT NULL,
  in_app      TINYINT(1) NOT NULL DEFAULT 1,
  email       TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (user_id, type),
  CONSTRAINT fk_np_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =========================================================
-- CATALOG & INVENTORY
-- =========================================================
CREATE TABLE categories (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name        VARCHAR(120) NOT NULL,
  code        VARCHAR(20) NULL,              -- e.g. DDC class 500
  description VARCHAR(255) NULL,
  is_active   TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY uq_categories_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE publishers (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name        VARCHAR(190) NOT NULL,
  place       VARCHAR(120) NULL,
  UNIQUE KEY uq_publishers_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE authors (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name        VARCHAR(190) NOT NULL,
  UNIQUE KEY uq_authors_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE subjects (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name        VARCHAR(190) NOT NULL,
  UNIQUE KEY uq_subjects_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tags (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name        VARCHAR(80) NOT NULL,
  UNIQUE KEY uq_tags_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE collection_types (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code          VARCHAR(20) NOT NULL,
  name          VARCHAR(80) NOT NULL,
  is_loanable   TINYINT(1) NOT NULL DEFAULT 1,      -- e.g. Reference = not for loan
  UNIQUE KEY uq_collection_types_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE locations (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  branch      VARCHAR(120) NOT NULL,
  name        VARCHAR(120) NOT NULL,     -- room / section
  is_pickup   TINYINT(1) NOT NULL DEFAULT 1,
  is_active   TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY uq_locations (branch, name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE books (
  id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  isbn               VARCHAR(17) NULL,
  title              VARCHAR(255) NOT NULL,
  subtitle           VARCHAR(255) NULL,
  publisher_id       INT UNSIGNED NULL,
  publication_year   SMALLINT UNSIGNED NULL,
  edition            VARCHAR(50) NULL,
  category_id        INT UNSIGNED NULL,
  collection_type_id INT UNSIGNED NOT NULL,
  language           VARCHAR(50) NOT NULL DEFAULT 'English',
  call_number        VARCHAR(60) NULL,
  description        TEXT NULL,
  pages              INT UNSIGNED NULL,
  cover_path         VARCHAR(255) NULL,
  acquisition_source VARCHAR(120) NULL,
  holds_allowed      TINYINT(1) NOT NULL DEFAULT 1,
  status             ENUM('active','archived') NOT NULL DEFAULT 'active',
  created_by         INT UNSIGNED NULL,
  created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  archived_at        DATETIME NULL,
  UNIQUE KEY uq_books_isbn (isbn),
  KEY ix_books_title (title),
  KEY ix_books_category (category_id, status),
  KEY ix_books_created (created_at),
  FULLTEXT KEY ft_books (title, subtitle, description),
  CONSTRAINT fk_books_publisher FOREIGN KEY (publisher_id) REFERENCES publishers(id) ON DELETE SET NULL,
  CONSTRAINT fk_books_category  FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL,
  CONSTRAINT fk_books_ctype     FOREIGN KEY (collection_type_id) REFERENCES collection_types(id),
  CONSTRAINT fk_books_created_by FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE book_authors (
  book_id     INT UNSIGNED NOT NULL,
  author_id   INT UNSIGNED NOT NULL,
  position    TINYINT UNSIGNED NOT NULL DEFAULT 1,
  PRIMARY KEY (book_id, author_id),
  KEY ix_ba_author (author_id),
  CONSTRAINT fk_ba_book FOREIGN KEY (book_id) REFERENCES books(id) ON DELETE CASCADE,
  CONSTRAINT fk_ba_author FOREIGN KEY (author_id) REFERENCES authors(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE book_subjects (
  book_id     INT UNSIGNED NOT NULL,
  subject_id  INT UNSIGNED NOT NULL,
  PRIMARY KEY (book_id, subject_id),
  CONSTRAINT fk_bs_book FOREIGN KEY (book_id) REFERENCES books(id) ON DELETE CASCADE,
  CONSTRAINT fk_bs_subject FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE book_tags (
  book_id     INT UNSIGNED NOT NULL,
  tag_id      INT UNSIGNED NOT NULL,
  PRIMARY KEY (book_id, tag_id),
  CONSTRAINT fk_bt_book FOREIGN KEY (book_id) REFERENCES books(id) ON DELETE CASCADE,
  CONSTRAINT fk_bt_tag FOREIGN KEY (tag_id) REFERENCES tags(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE book_images (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  book_id     INT UNSIGNED NOT NULL,
  path        VARCHAR(255) NOT NULL,
  is_primary  TINYINT(1) NOT NULL DEFAULT 0,
  uploaded_by INT UNSIGNED NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_bi_book (book_id),
  CONSTRAINT fk_bi_book FOREIGN KEY (book_id) REFERENCES books(id) ON DELETE CASCADE,
  CONSTRAINT fk_bi_user FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE book_copies (
  id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  book_id           INT UNSIGNED NOT NULL,
  accession_no      VARCHAR(30) NOT NULL,
  barcode           VARCHAR(40) NOT NULL,
  location_id       INT UNSIGNED NULL,
  shelf             VARCHAR(60) NULL,
  acquisition_date  DATE NULL,
  acquisition_cost  DECIMAL(10,2) NULL,
  `condition`       ENUM('new','good','fair','poor','damaged') NOT NULL DEFAULT 'good',
  status            ENUM('available','requested','reserved','on_hold','borrowed','overdue','lost','damaged',
                         'under_repair','in_transit','missing','archived','discarded') NOT NULL DEFAULT 'available',
  notes             VARCHAR(255) NULL,
  last_seen_at      DATETIME NULL,        -- last stocktake verification
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_copies_accession (accession_no),
  UNIQUE KEY uq_copies_barcode (barcode),
  KEY ix_copies_book_status (book_id, status),
  KEY ix_copies_status (status),
  CONSTRAINT fk_copies_book FOREIGN KEY (book_id) REFERENCES books(id),
  CONSTRAINT fk_copies_location FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE copy_status_history (
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  copy_id      INT UNSIGNED NOT NULL,
  from_status  VARCHAR(20) NULL,
  to_status    VARCHAR(20) NOT NULL,
  reason       VARCHAR(255) NULL,
  ref_type     VARCHAR(30) NULL,
  ref_id       INT UNSIGNED NULL,
  changed_by   INT UNSIGNED NULL,
  changed_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_csh_copy (copy_id, changed_at),
  CONSTRAINT fk_csh_copy FOREIGN KEY (copy_id) REFERENCES book_copies(id),
  CONSTRAINT fk_csh_user FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE acquisition_records (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  book_id        INT UNSIGNED NOT NULL,
  copies_added   INT UNSIGNED NOT NULL,
  source         VARCHAR(120) NULL,     -- purchase / donation / exchange
  supplier       VARCHAR(190) NULL,
  invoice_no     VARCHAR(60) NULL,
  unit_cost      DECIMAL(10,2) NULL,
  total_cost     DECIMAL(12,2) NULL,
  acquired_on    DATE NOT NULL,
  recorded_by    INT UNSIGNED NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_acq_date (acquired_on),
  CONSTRAINT fk_acq_book FOREIGN KEY (book_id) REFERENCES books(id),
  CONSTRAINT fk_acq_user FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE stocktaking_sessions (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name         VARCHAR(120) NOT NULL,
  location_id  INT UNSIGNED NULL,
  status       ENUM('open','closed') NOT NULL DEFAULT 'open',
  started_by   INT UNSIGNED NULL,
  started_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  closed_by    INT UNSIGNED NULL,
  closed_at    DATETIME NULL,
  notes        TEXT NULL,
  CONSTRAINT fk_ss_loc FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE SET NULL,
  CONSTRAINT fk_ss_start FOREIGN KEY (started_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_ss_close FOREIGN KEY (closed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE stocktaking_records (
  id             BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  session_id     INT UNSIGNED NOT NULL,
  copy_id        INT UNSIGNED NULL,
  scanned_code   VARCHAR(40) NOT NULL,
  result         ENUM('verified','not_found_in_system','wrong_location','unexpected_status','damaged') NOT NULL,
  expected_status VARCHAR(20) NULL,
  note           VARCHAR(255) NULL,
  scanned_by     INT UNSIGNED NULL,
  scanned_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_sr_session_copy (session_id, copy_id),
  KEY ix_sr_session (session_id, result),
  CONSTRAINT fk_sr_session FOREIGN KEY (session_id) REFERENCES stocktaking_sessions(id) ON DELETE CASCADE,
  CONSTRAINT fk_sr_copy FOREIGN KEY (copy_id) REFERENCES book_copies(id),
  CONSTRAINT fk_sr_user FOREIGN KEY (scanned_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE inventory_logs (
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  copy_id      INT UNSIGNED NULL,
  book_id      INT UNSIGNED NULL,
  action       VARCHAR(50) NOT NULL,    -- added, edited, condition_changed, discrepancy, found, ...
  details      VARCHAR(500) NULL,
  performed_by INT UNSIGNED NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_il_copy (copy_id, created_at),
  CONSTRAINT fk_il_copy FOREIGN KEY (copy_id) REFERENCES book_copies(id),
  CONSTRAINT fk_il_book FOREIGN KEY (book_id) REFERENCES books(id),
  CONSTRAINT fk_il_user FOREIGN KEY (performed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =========================================================
-- CIRCULATION
-- =========================================================
CREATE TABLE circulation_rules (
  id                    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  borrower_category_id  INT UNSIGNED NULL,     -- NULL = any
  collection_type_id    INT UNSIGNED NULL,     -- NULL = any
  loan_days             SMALLINT UNSIGNED NOT NULL DEFAULT 7,
  max_items             SMALLINT UNSIGNED NOT NULL DEFAULT 3,
  max_renewals          SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  renewal_days          SMALLINT UNSIGNED NOT NULL DEFAULT 7,
  fine_per_day          DECIMAL(10,2) NOT NULL DEFAULT 5.00,
  grace_days            SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  max_fine              DECIMAL(10,2) NULL,
  holds_allowed         TINYINT(1) NOT NULL DEFAULT 1,
  max_holds             SMALLINT UNSIGNED NOT NULL DEFAULT 3,
  updated_by            INT UNSIGNED NULL,
  updated_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  -- one rule per combination; NULL handling is enforced in application code
  KEY ix_cr_combo (borrower_category_id, collection_type_id),
  CONSTRAINT fk_cr_cat FOREIGN KEY (borrower_category_id) REFERENCES borrower_categories(id) ON DELETE CASCADE,
  CONSTRAINT fk_cr_ct FOREIGN KEY (collection_type_id) REFERENCES collection_types(id) ON DELETE CASCADE,
  CONSTRAINT fk_cr_user FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE holidays (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name        VARCHAR(120) NOT NULL,
  start_date  DATE NOT NULL,
  end_date    DATE NOT NULL,
  created_by  INT UNSIGNED NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_holidays_range (start_date, end_date),
  CONSTRAINT fk_holidays_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE borrowing_requests (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id          INT UNSIGNED NOT NULL,
  book_id          INT UNSIGNED NOT NULL,
  copy_id          INT UNSIGNED NULL,           -- allocated at approval
  status           ENUM('pending','approved','rejected','ready_for_pickup','checked_out','cancelled','expired') NOT NULL DEFAULT 'pending',
  -- guards one active request per user/title: set to book_id while active, NULL when closed
  active_book_id   INT UNSIGNED NULL,
  pickup_location_id INT UNSIGNED NULL,
  student_note     VARCHAR(255) NULL,
  rejection_reason VARCHAR(255) NULL,
  pickup_deadline  DATETIME NULL,
  processed_by     INT UNSIGNED NULL,
  processed_at     DATETIME NULL,
  loan_id          INT UNSIGNED NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_br_active (user_id, active_book_id),
  KEY ix_br_status (status, created_at),
  KEY ix_br_copy (copy_id),
  CONSTRAINT fk_br_user FOREIGN KEY (user_id) REFERENCES users(id),
  CONSTRAINT fk_br_book FOREIGN KEY (book_id) REFERENCES books(id),
  CONSTRAINT fk_br_copy FOREIGN KEY (copy_id) REFERENCES book_copies(id),
  CONSTRAINT fk_br_loc FOREIGN KEY (pickup_location_id) REFERENCES locations(id) ON DELETE SET NULL,
  CONSTRAINT fk_br_staff FOREIGN KEY (processed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE loans (
  id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id            INT UNSIGNED NOT NULL,
  copy_id            INT UNSIGNED NOT NULL,
  open_copy_id       INT UNSIGNED NULL,      -- = copy_id while open; NULL after close. UNIQUE prevents double checkout
  request_id         INT UNSIGNED NULL,
  reservation_id     INT UNSIGNED NULL,
  rule_id            INT UNSIGNED NULL,
  checked_out_at     DATETIME NOT NULL,
  due_at             DATETIME NOT NULL,
  returned_at        DATETIME NULL,
  status             ENUM('borrowed','overdue','returned','lost','claimed_returned') NOT NULL DEFAULT 'borrowed',
  renewal_count      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  -- snapshot of the rule in force at checkout (policy changes do not alter existing loans)
  fine_per_day       DECIMAL(10,2) NOT NULL,
  grace_days         SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  max_fine           DECIMAL(10,2) NULL,
  max_renewals       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  renewal_days       SMALLINT UNSIGNED NOT NULL DEFAULT 7,
  checked_out_by     INT UNSIGNED NULL,
  checked_in_by      INT UNSIGNED NULL,
  last_reminder_at   DATETIME NULL,
  created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_loans_open_copy (open_copy_id),
  KEY ix_loans_user (user_id, status),
  KEY ix_loans_status_due (status, due_at),
  KEY ix_loans_copy (copy_id),
  KEY ix_loans_checkout (checked_out_at),
  KEY ix_loans_returned (returned_at),
  CONSTRAINT fk_loans_user FOREIGN KEY (user_id) REFERENCES users(id),
  CONSTRAINT fk_loans_copy FOREIGN KEY (copy_id) REFERENCES book_copies(id),
  CONSTRAINT fk_loans_request FOREIGN KEY (request_id) REFERENCES borrowing_requests(id) ON DELETE SET NULL,
  CONSTRAINT fk_loans_rule FOREIGN KEY (rule_id) REFERENCES circulation_rules(id) ON DELETE SET NULL,
  CONSTRAINT fk_loans_out_by FOREIGN KEY (checked_out_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_loans_in_by FOREIGN KEY (checked_in_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE borrowing_requests
  ADD CONSTRAINT fk_br_loan FOREIGN KEY (loan_id) REFERENCES loans(id) ON DELETE SET NULL;

CREATE TABLE loan_renewals (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  loan_id         INT UNSIGNED NOT NULL,
  old_due_at      DATETIME NOT NULL,
  new_due_at      DATETIME NOT NULL,
  renewed_by      INT UNSIGNED NULL,
  is_override     TINYINT(1) NOT NULL DEFAULT 0,
  reason          VARCHAR(255) NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_lr_loan (loan_id),
  KEY ix_lr_created (created_at),
  CONSTRAINT fk_lr_loan FOREIGN KEY (loan_id) REFERENCES loans(id),
  CONSTRAINT fk_lr_user FOREIGN KEY (renewed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE return_records (
  id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  loan_id            INT UNSIGNED NOT NULL,
  returned_at        DATETIME NOT NULL,
  condition_before   VARCHAR(20) NULL,
  condition_after    VARCHAR(20) NOT NULL,
  outcome            ENUM('normal','damaged','lost') NOT NULL DEFAULT 'normal',
  days_late          INT NOT NULL DEFAULT 0,
  fine_assessed      DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  notes              VARCHAR(255) NULL,
  received_by        INT UNSIGNED NULL,
  created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_rr_loan (loan_id),
  CONSTRAINT fk_rr_loan FOREIGN KEY (loan_id) REFERENCES loans(id),
  CONSTRAINT fk_rr_user FOREIGN KEY (received_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE reservations (
  id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id             INT UNSIGNED NOT NULL,
  book_id             INT UNSIGNED NOT NULL,
  status              ENUM('waiting','ready_for_pickup','fulfilled','cancelled','expired','rejected') NOT NULL DEFAULT 'waiting',
  active_book_id      INT UNSIGNED NULL,       -- = book_id while waiting/ready; prevents duplicate active holds per user/title
  captured_copy_id    INT UNSIGNED NULL,       -- UNIQUE: a copy can be captured for only one hold
  pickup_location_id  INT UNSIGNED NULL,
  queued_at           DATETIME NOT NULL,       -- queue priority (FIFO); preserved if re-queued
  ready_at            DATETIME NULL,
  pickup_expires_at   DATETIME NULL,
  closed_at           DATETIME NULL,
  close_reason        VARCHAR(255) NULL,
  processed_by        INT UNSIGNED NULL,
  loan_id             INT UNSIGNED NULL,
  created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_res_active (user_id, active_book_id),
  UNIQUE KEY uq_res_captured (captured_copy_id),
  KEY ix_res_queue (book_id, status, queued_at),
  CONSTRAINT fk_res_user FOREIGN KEY (user_id) REFERENCES users(id),
  CONSTRAINT fk_res_book FOREIGN KEY (book_id) REFERENCES books(id),
  CONSTRAINT fk_res_copy FOREIGN KEY (captured_copy_id) REFERENCES book_copies(id),
  CONSTRAINT fk_res_loc FOREIGN KEY (pickup_location_id) REFERENCES locations(id) ON DELETE SET NULL,
  CONSTRAINT fk_res_staff FOREIGN KEY (processed_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_res_loan FOREIGN KEY (loan_id) REFERENCES loans(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE loans
  ADD CONSTRAINT fk_loans_res FOREIGN KEY (reservation_id) REFERENCES reservations(id) ON DELETE SET NULL;

CREATE TABLE reservation_history (
  id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  reservation_id  INT UNSIGNED NOT NULL,
  from_status     VARCHAR(20) NULL,
  to_status       VARCHAR(20) NOT NULL,
  copy_id         INT UNSIGNED NULL,
  note            VARCHAR(255) NULL,
  changed_by      INT UNSIGNED NULL,
  changed_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_rh_res (reservation_id),
  CONSTRAINT fk_rh_res FOREIGN KEY (reservation_id) REFERENCES reservations(id) ON DELETE CASCADE,
  CONSTRAINT fk_rh_user FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =========================================================
-- APPOINTMENTS
-- =========================================================
CREATE TABLE appointment_services (
  id                    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name                  VARCHAR(120) NOT NULL,
  description           TEXT NULL,
  duration_minutes      SMALLINT UNSIGNED NOT NULL DEFAULT 30,
  requires_approval     TINYINT(1) NOT NULL DEFAULT 0,
  max_days_ahead        SMALLINT UNSIGNED NOT NULL DEFAULT 30,
  cancel_hours_before   SMALLINT UNSIGNED NOT NULL DEFAULT 2,
  is_active             TINYINT(1) NOT NULL DEFAULT 1,
  created_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_as_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE appointment_resources (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  service_id    INT UNSIGNED NOT NULL,
  name          VARCHAR(120) NOT NULL,        -- e.g. "Study Room A", "Librarian desk 1", "PC-03"
  capacity      SMALLINT UNSIGNED NOT NULL DEFAULT 1,  -- simultaneous bookings allowed
  is_exclusive  TINYINT(1) NOT NULL DEFAULT 1,         -- exclusive = capacity 1 booking per slot
  staff_user_id INT UNSIGNED NULL,
  is_active     TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY uq_ar (service_id, name),
  CONSTRAINT fk_ar_service FOREIGN KEY (service_id) REFERENCES appointment_services(id) ON DELETE CASCADE,
  CONSTRAINT fk_ar_staff FOREIGN KEY (staff_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE appointment_schedules (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  service_id   INT UNSIGNED NOT NULL,
  weekday      TINYINT UNSIGNED NOT NULL,   -- 1=Mon .. 7=Sun (ISO-8601)
  start_time   TIME NOT NULL,
  end_time     TIME NOT NULL,
  KEY ix_asch (service_id, weekday),
  CONSTRAINT fk_asch_service FOREIGN KEY (service_id) REFERENCES appointment_services(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE appointment_blackouts (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  service_id    INT UNSIGNED NULL,        -- NULL = all services
  resource_id   INT UNSIGNED NULL,        -- NULL = all resources of service
  start_at      DATETIME NOT NULL,
  end_at        DATETIME NOT NULL,
  reason        VARCHAR(255) NULL,
  created_by    INT UNSIGNED NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_ab_range (start_at, end_at),
  CONSTRAINT fk_ab_service FOREIGN KEY (service_id) REFERENCES appointment_services(id) ON DELETE CASCADE,
  CONSTRAINT fk_ab_res FOREIGN KEY (resource_id) REFERENCES appointment_resources(id) ON DELETE CASCADE,
  CONSTRAINT fk_ab_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE appointments (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id        INT UNSIGNED NOT NULL,
  service_id     INT UNSIGNED NOT NULL,
  resource_id    INT UNSIGNED NOT NULL,
  start_at       DATETIME NOT NULL,
  end_at         DATETIME NOT NULL,
  status         ENUM('pending','confirmed','rejected','cancelled','completed','no_show') NOT NULL DEFAULT 'pending',
  purpose        VARCHAR(255) NULL,
  staff_note     VARCHAR(255) NULL,
  cancel_reason  VARCHAR(255) NULL,
  rescheduled_from INT UNSIGNED NULL,
  processed_by   INT UNSIGNED NULL,
  reminder_sent_at DATETIME NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY ix_appt_resource_time (resource_id, start_at, end_at, status),
  KEY ix_appt_user (user_id, start_at),
  KEY ix_appt_status (status, start_at),
  CONSTRAINT fk_appt_user FOREIGN KEY (user_id) REFERENCES users(id),
  CONSTRAINT fk_appt_service FOREIGN KEY (service_id) REFERENCES appointment_services(id),
  CONSTRAINT fk_appt_res FOREIGN KEY (resource_id) REFERENCES appointment_resources(id),
  CONSTRAINT fk_appt_from FOREIGN KEY (rescheduled_from) REFERENCES appointments(id) ON DELETE SET NULL,
  CONSTRAINT fk_appt_staff FOREIGN KEY (processed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =========================================================
-- FINES & PAYMENTS
-- =========================================================
CREATE TABLE fines (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id          INT UNSIGNED NOT NULL,
  loan_id          INT UNSIGNED NULL,
  appointment_id   INT UNSIGNED NULL,
  fine_type        ENUM('overdue','lost','damaged','unreturned','violation','appointment','other') NOT NULL,
  -- auto-fine idempotency: one overdue/lost/damaged fine per loan. NULL for manual charges.
  auto_key         VARCHAR(40) NULL,
  description      VARCHAR(255) NOT NULL,
  amount           DECIMAL(10,2) NOT NULL,          -- assessed amount (may grow while overdue accrues)
  amount_paid      DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  amount_waived    DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  status           ENUM('accruing','unpaid','partially_paid','paid','waived','disputed','reversed') NOT NULL DEFAULT 'unpaid',
  is_final         TINYINT(1) NOT NULL DEFAULT 1,  -- 0 while overdue loan still open
  days_late        INT NULL,
  created_by       INT UNSIGNED NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_fines_auto (auto_key),
  KEY ix_fines_user_status (user_id, status),
  KEY ix_fines_loan (loan_id),
  KEY ix_fines_created (created_at),
  CONSTRAINT fk_fines_user FOREIGN KEY (user_id) REFERENCES users(id),
  CONSTRAINT fk_fines_loan FOREIGN KEY (loan_id) REFERENCES loans(id),
  CONSTRAINT fk_fines_appt FOREIGN KEY (appointment_id) REFERENCES appointments(id),
  CONSTRAINT fk_fines_user_c FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT chk_fines_amounts CHECK (amount >= 0 AND amount_paid >= 0 AND amount_waived >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payments (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  receipt_no      VARCHAR(30) NOT NULL,
  user_id         INT UNSIGNED NOT NULL,
  amount          DECIMAL(10,2) NOT NULL,
  method          ENUM('cash','gcash','bank_transfer','card','other') NOT NULL DEFAULT 'cash',
  reference_no    VARCHAR(80) NULL,
  status          ENUM('posted','reversed') NOT NULL DEFAULT 'posted',
  notes           VARCHAR(255) NULL,
  paid_at         DATETIME NOT NULL,
  processed_by    INT UNSIGNED NULL,
  reversed_by     INT UNSIGNED NULL,
  reversed_at     DATETIME NULL,
  reversal_reason VARCHAR(255) NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_payments_receipt (receipt_no),
  KEY ix_payments_user (user_id, paid_at),
  KEY ix_payments_paid (paid_at, status),
  CONSTRAINT fk_pay_user FOREIGN KEY (user_id) REFERENCES users(id),
  CONSTRAINT fk_pay_staff FOREIGN KEY (processed_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_pay_rev FOREIGN KEY (reversed_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT chk_payments_amount CHECK (amount > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payment_allocations (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  payment_id  INT UNSIGNED NOT NULL,
  fine_id     INT UNSIGNED NOT NULL,
  amount      DECIMAL(10,2) NOT NULL,
  UNIQUE KEY uq_pa (payment_id, fine_id),
  KEY ix_pa_fine (fine_id),
  CONSTRAINT fk_pa_payment FOREIGN KEY (payment_id) REFERENCES payments(id),
  CONSTRAINT fk_pa_fine FOREIGN KEY (fine_id) REFERENCES fines(id),
  CONSTRAINT chk_pa_amount CHECK (amount > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fine_adjustments (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  fine_id       INT UNSIGNED NOT NULL,
  type          ENUM('waiver','reversal','recalculation','increase','decrease','dispute_hold','dispute_release') NOT NULL,
  amount        DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  old_amount    DECIMAL(10,2) NULL,
  new_amount    DECIMAL(10,2) NULL,
  reason        VARCHAR(255) NOT NULL,
  authorized_by INT UNSIGNED NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_fa_fine (fine_id),
  KEY ix_fa_created (type, created_at),
  CONSTRAINT fk_fa_fine FOREIGN KEY (fine_id) REFERENCES fines(id),
  CONSTRAINT fk_fa_user FOREIGN KEY (authorized_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fine_disputes (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  fine_id       INT UNSIGNED NOT NULL,
  user_id       INT UNSIGNED NOT NULL,
  reason        TEXT NOT NULL,
  status        ENUM('open','accepted','rejected','withdrawn') NOT NULL DEFAULT 'open',
  prior_status  VARCHAR(20) NULL,
  resolution    VARCHAR(255) NULL,
  resolved_by   INT UNSIGNED NULL,
  resolved_at   DATETIME NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_fd_status (status),
  KEY ix_fd_fine (fine_id),
  CONSTRAINT fk_fd_fine FOREIGN KEY (fine_id) REFERENCES fines(id),
  CONSTRAINT fk_fd_user FOREIGN KEY (user_id) REFERENCES users(id),
  CONSTRAINT fk_fd_res FOREIGN KEY (resolved_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =========================================================
-- ADMINISTRATION & CMS
-- =========================================================
CREATE TABLE system_settings (
  `key`       VARCHAR(80) PRIMARY KEY,
  `value`     TEXT NULL,
  type        ENUM('string','int','decimal','bool','text','json','time') NOT NULL DEFAULT 'string',
  `group`     VARCHAR(40) NOT NULL DEFAULT 'general',
  label       VARCHAR(120) NOT NULL,
  updated_by  INT UNSIGNED NULL,
  updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_ss_user FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE announcements (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title         VARCHAR(190) NOT NULL,
  body          TEXT NOT NULL,
  type          ENUM('announcement','news') NOT NULL DEFAULT 'announcement',
  audience      ENUM('public','students','staff') NOT NULL DEFAULT 'public',
  is_pinned     TINYINT(1) NOT NULL DEFAULT 0,
  is_published  TINYINT(1) NOT NULL DEFAULT 1,
  publish_at    DATETIME NULL,
  expires_at    DATETIME NULL,
  created_by    INT UNSIGNED NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY ix_ann_pub (is_published, publish_at),
  CONSTRAINT fk_ann_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE content_pages (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slug          VARCHAR(60) NOT NULL,
  title         VARCHAR(190) NOT NULL,
  body          MEDIUMTEXT NOT NULL,        -- limited Markdown-like formatting, rendered safely
  show_in_footer TINYINT(1) NOT NULL DEFAULT 1,
  is_published  TINYINT(1) NOT NULL DEFAULT 1,
  updated_by    INT UNSIGNED NULL,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_cp_slug (slug),
  CONSTRAINT fk_cp_user FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE faqs (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  question     VARCHAR(255) NOT NULL,
  answer       TEXT NOT NULL,
  sort_order   SMALLINT NOT NULL DEFAULT 0,
  is_published TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE audit_logs (
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  actor_id     INT UNSIGNED NULL,
  action       VARCHAR(80) NOT NULL,
  entity_type  VARCHAR(40) NULL,
  entity_id    BIGINT UNSIGNED NULL,
  summary      VARCHAR(255) NULL,
  before_data  TEXT NULL,
  after_data   TEXT NULL,
  ip_address   VARCHAR(45) NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_audit_actor (actor_id, created_at),
  KEY ix_audit_entity (entity_type, entity_id),
  KEY ix_audit_action (action, created_at),
  CONSTRAINT fk_audit_actor FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE activity_logs (
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id      INT UNSIGNED NULL,
  activity     VARCHAR(80) NOT NULL,      -- login, logout, password_changed, profile_updated, ...
  details      VARCHAR(255) NULL,
  ip_address   VARCHAR(45) NULL,
  user_agent   VARCHAR(255) NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_act_user (user_id, created_at),
  CONSTRAINT fk_act_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE scheduler_runs (
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  job          VARCHAR(60) NOT NULL,
  started_at   DATETIME NOT NULL,
  finished_at  DATETIME NULL,
  status       ENUM('running','ok','failed') NOT NULL DEFAULT 'running',
  summary      VARCHAR(500) NULL,
  triggered_by VARCHAR(30) NOT NULL DEFAULT 'cron',
  KEY ix_sr_job (job, started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE sequences (
  name         VARCHAR(40) PRIMARY KEY,   -- receipt numbers, accession numbers
  next_value   BIGINT UNSIGNED NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
