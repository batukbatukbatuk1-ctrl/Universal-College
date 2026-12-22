-- Load only into a new test database after 001_schema.sql.
CREATE TEMPORARY TABLE numbers(n INT PRIMARY KEY);
INSERT INTO numbers WITH digits(n) AS (SELECT 0 UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9) SELECT a.n+10*b.n+100*c.n+1000*d.n+1 FROM digits a CROSS JOIN digits b CROSS JOIN digits c CROSS JOIN digits d;
INSERT INTO users(username,email,name,role_id,active) SELECT CONCAT('teacher',n),CONCAT('teacher',n,'@example.invalid'),CONCAT('Demo Teacher ',n),'teacher',1 FROM numbers WHERE n<=100 ORDER BY n;
INSERT INTO teachers SELECT id FROM users WHERE role_id='teacher';
INSERT INTO `groups`(name) SELECT CONCAT('Demo Group ',LPAD(n,4,'0')) FROM numbers WHERE n<=1000 ORDER BY n;
INSERT INTO students(code,name) SELECT CONCAT('DEMO',LPAD(n,5,'0')),CONCAT('Demo Student ',n) FROM numbers ORDER BY n;
INSERT INTO enrollments SELECT id,1+FLOOR((id-1)/10) FROM students;
INSERT INTO subjects(name) VALUES ('Demo Mathematics');
INSERT INTO academic_years(name) VALUES ('Demo academic year');
INSERT INTO semesters(name,year_id,starts,ends) VALUES ('Demo semester',1,'2020-01-01','2035-12-31');
INSERT INTO teacher_assignments(teacher_id,group_id,subject_id,semester_id) SELECT 1+MOD(id-1,100),id,1,1 FROM `groups` ORDER BY id;
INSERT INTO lessons(assignment_id,day,period_id) SELECT id,CURRENT_DATE,1 FROM teacher_assignments;
INSERT INTO attendance(student_id,lesson_id,status) SELECT e.student_id,l.id,CASE MOD(e.student_id,6) WHEN 0 THEN 'unrecorded' WHEN 1 THEN 'present' WHEN 2 THEN 'present' WHEN 3 THEN 'late' WHEN 4 THEN 'absent' ELSE 'excused' END FROM enrollments e JOIN teacher_assignments a ON a.group_id=e.group_id JOIN lessons l ON l.assignment_id=a.id;

