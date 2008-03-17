CREATE TABLE studs (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(255) NOT NULL,
    prefix VARCHAR(255) DEFAULT NULL,
    contact_name VARCHAR(255) DEFAULT NULL,
    email VARCHAR(255) DEFAULT NULL,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

CREATE TABLE users (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    username VARCHAR(255) NOT NULL,
    password_hash VARCHAR(64) NOT NULL,
    salt VARCHAR(64) NOT NULL,
    role ENUM('admin') NOT NULL DEFAULT 'admin',
    active TINYINT NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

CREATE TABLE animals (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    stud_id INT UNSIGNED NOT NULL,
    name VARCHAR(255) NOT NULL,
    studbook_number VARCHAR(255) NOT NULL,
    sex ENUM('M', 'F') NOT NULL,
    date_of_birth DATE DEFAULT NULL,
    sire_id INT UNSIGNED DEFAULT NULL,
    dam_id INT UNSIGNED DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_animals_studbook_number (studbook_number),
    KEY idx_animals_stud_id (stud_id),
    KEY idx_animals_sire_id (sire_id),
    KEY idx_animals_dam_id (dam_id),
    CONSTRAINT fk_animals_stud FOREIGN KEY (stud_id)
        REFERENCES studs (id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_animals_sire FOREIGN KEY (sire_id)
        REFERENCES animals (id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_animals_dam FOREIGN KEY (dam_id)
        REFERENCES animals (id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

CREATE TABLE evaluations (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    animal_id INT UNSIGNED NOT NULL,
    conformation TINYINT NOT NULL,
    movement TINYINT NOT NULL,
    temperament TINYINT NOT NULL,
    notes TEXT NOT NULL,
    evaluated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_evaluations_animal_id (animal_id),
    CONSTRAINT fk_evaluations_animal FOREIGN KEY (animal_id)
        REFERENCES animals (id) ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
