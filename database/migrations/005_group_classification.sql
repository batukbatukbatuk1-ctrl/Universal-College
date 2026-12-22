ALTER TABLE `groups`
    ADD COLUMN grade_level TINYINT UNSIGNED NULL,
    ADD COLUMN group_year SMALLINT UNSIGNED NULL,
    ADD CONSTRAINT groups_grade_level CHECK (grade_level BETWEEN 1 AND 3),
    ADD CONSTRAINT groups_group_year CHECK (group_year BETWEEN 1900 AND 2199),
    ADD INDEX groups_year_grade (group_year, grade_level, id);
