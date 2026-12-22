ALTER TABLE subjects
    ADD COLUMN subject_code VARCHAR(32) NULL UNIQUE,
    ADD COLUMN description VARCHAR(150) NULL;

CREATE TABLE timetable (
    id INT PRIMARY KEY AUTO_INCREMENT,
    assignment_id INT NOT NULL,
    weekday_no TINYINT NOT NULL CHECK (weekday_no BETWEEN 1 AND 5),
    period_id INT NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    CHECK (start_time >= '00:00:00' AND start_time < end_time AND end_time < '24:00:00'),
    UNIQUE (assignment_id, weekday_no, period_id),
    INDEX (weekday_no, period_id),
    FOREIGN KEY (assignment_id) REFERENCES teacher_assignments(id),
    FOREIGN KEY (period_id) REFERENCES lesson_periods(id)
);

ALTER TABLE lessons ADD COLUMN is_sample BOOLEAN NOT NULL DEFAULT 0;
ALTER TABLE attendance ADD COLUMN is_sample BOOLEAN NOT NULL DEFAULT 0;
CREATE TABLE sample_records (
    kind VARCHAR(32) NOT NULL,
    sample_key VARCHAR(64) NOT NULL,
    record_id INT NOT NULL,
    PRIMARY KEY (kind, sample_key),
    UNIQUE (kind, record_id)
);
