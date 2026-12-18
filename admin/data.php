<?php
declare(strict_types=1);

$periods = academic_periods();
$activePeriod = $periods[0] ?? '';
$periodRows = $pdo->query(
    'SELECT period_name, school_year, semester, is_active FROM academic_periods
     ORDER BY school_year DESC, FIELD(semester, \'Ganjil\', \'Genap\'), id DESC'
)->fetchAll();
$activePeriodRow = null;
$__whileItems_0 = $periodRows;
$__whileKeys_0 = array_keys($__whileItems_0);
$__whileIndex_0 = -1;
while (++$__whileIndex_0 < count($__whileKeys_0)) {
    $periodRow = $__whileItems_0[$__whileKeys_0[$__whileIndex_0]];
    if ((int) $periodRow['is_active'] === 1) {
        $activePeriodRow = $periodRow;
        break;
    }
}
$availableSchoolYears = array_values(array_unique(array_column($periodRows, 'school_year')));
$classes = $pdo->query(
    'SELECT id, class_name, grade_level, major, class_type, curriculum FROM classes ORDER BY grade_level, class_name'
)->fetchAll();
$classRows = [];
if ($tab === 'classes') {
    $classRows = $pdo->query(
        'SELECT c.id, c.class_name, c.grade_level, c.major, c.class_type, c.curriculum,
                u.full_name AS homeroom_name, COUNT(DISTINCT s.id) AS students
         FROM classes AS c
         LEFT JOIN users AS u ON u.id = c.homeroom_id
         LEFT JOIN students AS s ON s.class_id = c.id AND s.status = \'active\'
         GROUP BY c.id
         ORDER BY c.grade_level, c.class_name'
    )->fetchAll();
}
$gradeLabels = [7 => 'VII', 8 => 'VIII', 9 => 'IX'];
$requestedClassGrade = $_GET['grade_level'] ?? '7';
$selectedClassGrade = is_string($requestedClassGrade)
    && in_array($requestedClassGrade, ['all', '7', '8', '9'], true)
    ? $requestedClassGrade
    : '7';
$teachers = $pdo->query('SELECT id, full_name, employee_number FROM users WHERE role IN (\'guru\', \'wali\') AND is_active = 1 ORDER BY full_name')->fetchAll();
$subjects = $pdo->query(
    'SELECT subject.id, subject.subject_code, subject.subject_name, subject.curriculum_group,
            subject.parent_group, subject.major, subject.weekly_hours, subject.sort_order,
            GROUP_CONCAT(mapping.curriculum ORDER BY mapping.curriculum SEPARATOR \', \') AS curricula
     FROM subjects AS subject
     LEFT JOIN subject_curricula AS mapping ON mapping.subject_id = subject.id
     GROUP BY subject.id
     ORDER BY subject.curriculum_group, subject.sort_order, subject.id'
)->fetchAll();
$subjectToEdit = null;
$subjectCurriculums = curriculum_options();
$editSubjectId = (int) ($_GET['edit_subject_id'] ?? 0);
if ($editSubjectId > 0) {
    $statement = $pdo->prepare('SELECT * FROM subjects WHERE id = :id');
    $statement->execute(['id' => $editSubjectId]);
    $subjectToEdit = $statement->fetch() ?: null;
    if ($subjectToEdit) {
        $statement = $pdo->prepare('SELECT curriculum FROM subject_curricula WHERE subject_id = :subject_id');
        $statement->execute(['subject_id' => $editSubjectId]);
        $subjectCurriculums = $statement->fetchAll(PDO::FETCH_COLUMN);
    }
}
$classToEdit = null;
$editClassId = (int) ($_GET['edit_class_id'] ?? 0);
if ($editClassId > 0) {
    $statement = $pdo->prepare('SELECT * FROM classes WHERE id = :id');
    $statement->execute(['id' => $editClassId]);
    $classToEdit = $statement->fetch() ?: null;
}
$recaptchaKeysConfigured = (getenv('RDM_RECAPTCHA_SITE_KEY') ?: '') !== ''
    && (getenv('RDM_RECAPTCHA_SECRET_KEY') ?: '') !== ''
    && function_exists('curl_init');
$recaptchaEnabled = app_setting('recaptcha_enabled', '0') === '1' && $recaptchaKeysConfigured;
$activities = $pdo->query('SELECT id, activity_code, activity_name FROM extracurriculars ORDER BY activity_name')->fetchAll();
$schoolProfileStatement = $pdo->query('SELECT * FROM school_profile WHERE id = 1');
$schoolProfile = $schoolProfileStatement->fetch() ?: [
    'school_name' => 'MTsN Mojosari',
    'nsm' => '',
    'npsn' => '',
    'address' => '',
    'district' => '',
    'regency' => '',
    'province' => '',
    'headmaster_name' => '',
    'headmaster_employee_number' => '',
];
