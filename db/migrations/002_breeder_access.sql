ALTER TABLE users
    MODIFY COLUMN role ENUM('admin', 'breeder') NOT NULL DEFAULT 'admin',
    ADD COLUMN current_stud_id INT UNSIGNED DEFAULT NULL,
    ADD KEY idx_users_current_stud_id (current_stud_id),
    ADD CONSTRAINT fk_users_current_stud FOREIGN KEY (current_stud_id)
        REFERENCES studs (id) ON DELETE SET NULL ON UPDATE RESTRICT;

CREATE TABLE breeder_studs (
    user_id INT UNSIGNED NOT NULL,
    stud_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (user_id, stud_id),
    KEY idx_breeder_studs_stud_id (stud_id),
    CONSTRAINT fk_breeder_studs_user FOREIGN KEY (user_id)
        REFERENCES users (id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_breeder_studs_stud FOREIGN KEY (stud_id)
        REFERENCES studs (id) ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
