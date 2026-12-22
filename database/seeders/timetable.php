<?php
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require __DIR__ . '/../../config/app.php';
require ROOT . '/app/services/attendance.php';

if (!in_array(envv('APP_ENV'), ['test', 'local'], true)) {
    throw new RuntimeException('Use a local or test database.');
}
function reject(string $key = 'invalid'): never
{
    throw new RuntimeException($key);
}

// Resolve only rows owned by this seed. A collision with an unrelated row rolls back the batch.
function sampleId(string $kind, string $key, callable $create): int
{
    $existing = one('SELECT record_id FROM sample_records WHERE kind=? AND sample_key=?', [$kind, $key]);
    if ($existing) {
        return (int) $existing;
    }
    $id = $create();
    query('INSERT INTO sample_records(kind,sample_key,record_id) VALUES(?,?,?)', [$kind, $key, $id]);
    return $id;
}
function insertSample(string $sql, array $values): int
{
    query($sql, $values);
    return (int) db()->lastInsertId();
}

$curriculum = [
    'MON' => ['Монгол хэл', 'Хэл зүй, найруулга, зөв бичих дүрэм', 'Б. Оюунчимэг'],
    'SCR' => ['Монгол бичиг', 'Үндэсний бичгээр уншиж, бичих', 'Д. Номиндарь'],
    'LIT' => ['Уран зохиол', 'Зохиол уншиж, дүр ба утгыг тайлбарлах', 'Ц. Төгөлдөр'],
    'MAT' => ['Математик', 'Алгебр, геометр, бодлого бодох арга', 'Г. Баттулга'],
    'ENG' => ['Англи хэл', 'Англи хэлний яриа, сонсгол, уншлага', 'С. Энхжин'],
    'RUS' => ['Орос хэл', 'Орос хэлний үгсийн сан, харилцан яриа', 'П. Ариунзаяа'],
    'PHY' => ['Физик', 'Хөдөлгөөн, хүч, энерги, цахилгаан', 'Т. Мөнхтөр'],
    'CHE' => ['Хими', 'Бодисын бүтэц, шинж чанар, урвал', 'Н. Хулан'],
    'BIO' => ['Биологи', 'Амьд бие, эс, удамшил ба экологи', 'Ж. Саруул'],
    'GEO' => ['Газарзүй', 'Дэлхийн байгаль, хүн ам, газрын зураг', 'Р. Билгүүн'],
    'HIS' => ['Түүх', 'Монголын болон дэлхийн түүх', 'Б. Тэмүүлэн'],
    'SOC' => ['Нийгэм судлал', 'Нийгэм, эдийн засаг, эрх зүй', 'Д. Уянга'],
    'ICT' => ['Мэдээлэл зүй', 'Алгоритм, программчлал, мэдээллийн технологи', 'О. Ананд'],
    'HLT' => ['Эрүүл мэнд', 'Эрүүл дадал, харилцаа, өөрийгөө хамгаалах', 'Ч. Мишээл'],
    'PE' => ['Биеийн тамир', 'Дасгал хөдөлгөөн, багийн спорт', 'Л. Ганзориг'],
    'ART' => ['Дүрслэх урлаг', 'Зураг, өнгө, зохиомж', 'Э. Солонго'],
    'MUS' => ['Хөгжим', 'Хэмнэл, ая, хөгжим сонсох ба дуулах', 'М. Эгшиглэн'],
    'TEC' => ['Технологи', 'Зохион бүтээх, материал боловсруулах', 'Х. Төгсбаяр'],
    'ETH' => ['Иргэний ёс зүйн боловсрол', 'Хүндлэл, хариуцлага, иргэний оролцоо', 'А. Өнөржаргал'],
];
$week = [
    1 => ['MAT','MON','ENG','PHY','ICT'],
    2 => ['BIO','MAT','HIS','ENG','PE'],
    3 => ['SCR','CHE','GEO','RUS','ART'],
    4 => ['LIT','SOC','MAT','HLT','TEC'],
    5 => ['MON','MUS','ETH','ENG','PE'],
];
$days = schoolDays(date('Y-m-d'));
if (!one("SELECT GET_LOCK('uc_timetable_seed',10)")) {
    reject('Seed is busy');
}
transaction(function () use ($curriculum, $week, $days) {
    $year = sampleId('year', 'school', fn() => insertSample('INSERT INTO academic_years(name) VALUES(?)', ['Туршилтын жил']));
    $semester = sampleId('semester', 'school', fn() => insertSample(
        'INSERT INTO semesters(name,year_id,starts,ends) VALUES(?,?,?,?)',
        ['Туршилтын улирал', $year, '2020-01-01', '2099-12-31']));
    if (!one('SELECT 1 FROM semesters WHERE id=? AND starts<=? AND ends>=?', [$semester, $days[0], $days[4]])) {
        reject('Dates outside sample semester');
    }
    query("UPDATE subjects SET subject_code=COALESCE(subject_code,'DEMO-MAT'),
        description=COALESCE(description,'Математикийн өмнөх туршилтын хичээл')
        WHERE name='Demo Mathematics' AND (subject_code IS NULL OR description IS NULL)");
    foreach ($curriculum as $code => [$name, $description, $teacher]) {
        $subject = one('SELECT id FROM subjects WHERE name=? FOR UPDATE', [$name]);
        if (!$subject) {
            $subject = sampleId('subject', $code, fn() => insertSample(
                'INSERT INTO subjects(name,subject_code,description) VALUES(?,?,?)', [$name, $code, $description]));
        } else {
            query("UPDATE subjects SET subject_code=COALESCE(NULLIF(subject_code,''),?),
                description=COALESCE(NULLIF(description,''),?) WHERE id=?", [$code, $description, $subject]);
        }
        $teacherId = sampleId('teacher', $code, function () use ($code, $teacher) {
            $username = 'sample_' . strtolower($code);
            $display = $teacher . ' (Туршилт)';
            if (one('SELECT 1 FROM users WHERE name IN (?,?) OR username=? OR email=?',
                [$teacher, $display, $username, $username . '@example.invalid'])) {
                reject("Teacher already exists: $code");
            }
            $id = insertSample("INSERT INTO users(username,email,name,role_id,active) VALUES(?,?,?,'teacher',1)",
                [$username, $username . '@example.invalid', $display]);
            query('INSERT INTO teachers(id) VALUES(?)', [$id]);
            return $id;
        });
        $subjects[$code] = [$subject, $teacherId];
    }
    for ($n = 1; $n <= 5; $n++) {
        $periods[$n] = one('SELECT id FROM lesson_periods WHERE name=?', [(string)$n]);
        if (!$periods[$n]) {
            reject("Missing period $n");
        }
    }
    foreach (['А','Б'] as $shift => $letter) {
        $group = sampleId('group', $letter, fn() => insertSample(
            'INSERT INTO `groups`(name,grade_level,group_year) VALUES(?,1,?)',
            ["Туршилт 1$letter - " . date('Y'), date('Y')]));
        $students = [];
        for ($i = 1; $i <= 20; $i++) {
            $key = sprintf('SAMPLE-%d-%02d', $shift + 1, $i);
            $students[] = sampleId('student', $key, function () use ($group, $letter, $i, $key) {
                $id = insertSample('INSERT INTO students(code,name) VALUES(?,?)', [$key, "Туршилтын сурагч $letter-$i"]);
                query('INSERT INTO enrollments(student_id,group_id) VALUES(?,?)', [$id,$group]);
                return $id;
            });
        }
        foreach ($subjects as $code => [$subject, $teacher]) {
            $assignments[$code] = sampleId('assignment', "$letter-$code", fn() => insertSample(
                'INSERT INTO teacher_assignments(teacher_id,group_id,subject_id,semester_id) VALUES(?,?,?,?)',
                [$teacher, $group, $subject, $semester]));
        }
        foreach ($week as $weekday => $codes) {
            foreach ($periods as $n => $period) {
                $assignment = $assignments[$codes[($n - 1 + $shift) % 5]];
                $start = new DateTimeImmutable('08:00 +' . (($n - 1) * 50) . ' minutes');
                sampleId('slot', "$letter-$weekday-$n", fn() => addSlot($assignment, $weekday, $period,
                    $start->format('H:i'), $start->modify('+40 minutes')->format('H:i')));
            }
        }
        foreach ($days as $date) {
            $slots = query("SELECT t.assignment_id,t.period_id FROM timetable t
                JOIN teacher_assignments a ON a.id=t.assignment_id JOIN sample_records sr ON sr.kind='slot' AND sr.record_id=t.id
                WHERE a.group_id=? AND a.semester_id=? AND t.weekday_no=WEEKDAY(?)+1", [$group,$semester,$date]);
            foreach ($slots as $slot) {
                $args = [$slot['assignment_id'],$date,$slot['period_id']];
                if (one('SELECT 1 FROM lessons WHERE assignment_id=? AND day=? AND period_id=?', $args)) {
                    continue;
                }
                $lesson = insertSample('INSERT INTO lessons(assignment_id,day,period_id,is_sample) VALUES(?,?,?,1)', $args);
                foreach ($students as $student) {
                    $roll = hexdec(substr(hash('sha256', "$student-$date-$lesson"), 0, 6)) % 100;
                    $status = match (true) {
                        $roll < 85 => 'present', $roll < 90 => 'absent', $roll < 95 => 'late',
                        $roll < 98 => 'excused', default => 'sick',
                    };
                    query('INSERT INTO attendance(lesson_id,student_id,status,is_sample)
                        SELECT ?,student_id,?,1 FROM enrollments WHERE student_id=? AND group_id=?',
                        [$lesson,$status,$student,$group]);
                }
            }
        }
    }
});
echo "Sample timetable ready: $days[0] - $days[4]\n";
