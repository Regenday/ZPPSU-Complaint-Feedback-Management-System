<?php

function studentProgramYearCountForCollege(string $college, string $program): int
{
    $college = strtoupper(trim($college));
    $program = strtoupper(trim($program));

    if (strpos($college, 'SENIOR HIGH') !== false || $college === 'SHS') {
        return 2;
    }

    if (strpos($college, 'TECHNICAL EDUCATION') !== false || $college === 'DTE') {
        if (preg_match('/^(?:AIT\b|TTE\b)|\b2-YEAR\b|\bASSOCIATE\b/', $program)) {
            return 2;
        }
        return 3;
    }

    return 4;
}

function studentProgramCollegeFromName(string $program): string
{
    $program = strtoupper(trim($program));

    if (preg_match('/^(?:BS MARE\b|BACHELOR OF SCIENCE IN MARINE ENGINEERING\b)/', $program)) {
        return 'COLLEGE OF MARITIME EDUCATION (CME)';
    }
    if (preg_match('/^(?:BS CE\b|BSIT PPE\b|BS AT\b|BS COMPTECH\b|BS ELECT\b|BS ELEXT\b|BS RACT\b|BS MECHTECH\b|BSIT (?:CT|DT|FT|GTT)\b|BACHELOR OF SCIENCE IN (?:CIVIL|INDUSTRIAL|AUTOMOTIVE|COMPUTER|ELECTRICAL|ELECTRONICS|REFRIGERATION|MECHANICAL))/', $program)) {
        return 'COLLEGE OF ENGINEERING AND TECHNOLOGY (CET)';
    }
    if (preg_match('/^(?:BEED\b|BSED\b|BSEED\b|BPED\b|BTVTED\b|BTLED\b|BACHELOR OF (?:ELEMENTARY|SECONDARY|PHYSICAL|TECHNICAL-VOCATIONAL|TECHNOLOGY AND LIVELIHOOD))/', $program)) {
        return 'COLLEGE OF TEACHER EDUCATION (CTE)';
    }
    if (preg_match('/^(?:BS DEVCOM\b|BFA(?:-ID)?\b|BA FIL\b|BACHELOR OF (?:DEVELOPMENT COMMUNICATION|FINE ARTS|ARTS IN FILIPINO))/', $program)) {
        return 'COLLEGE OF ARTS, HUMANITIES AND SOCIAL SCIENCES (CAHSS)';
    }
    if (preg_match('/^(?:BS ENTREP\b|BS HM\b|BACHELOR OF SCIENCE IN (?:ENTREPRENEURSHIP|HOSPITALITY MANAGEMENT))/', $program)) {
        return 'SCHOOL OF BUSINESS ADMINISTRATION (SBA)';
    }
    if (preg_match('/^(?:BS INFOTECH\b|BACHELOR OF SCIENCE IN INFORMATION TECHNOLOGY\b)/', $program)) {
        return 'COLLEGE OF INFORMATION COMPUTING STUDIES (CICS)';
    }
    if (preg_match('/^(?:AIT\b|TTE\b|DT\b|TITE\b|2-YEAR (?:ASSOCIATE|TRADE TECHNICAL)\b|3-YEAR (?:DIPLOMA|TRADE INDUSTRIAL TECHNICAL)\b)/', $program)) {
        return 'DEPARTMENT OF TECHNICAL EDUCATION (DTE)';
    }
    if (preg_match('/^(?:GAS\b|STEM\b|TVL\b|GENERAL ACADEMIC STRAND\b|SCIENCE, TECHNOLOGY, ENGINEERING AND MATHEMATICS\b)/', $program)) {
        return 'SENIOR HIGH SCHOOL (SHS)';
    }

    return 'Unassigned';
}

function studentProgramYearCount(string $program, ?mysqli $db = null): int
{
    $program = trim($program);
    if ($program !== '' && $db !== null) {
        $statement = mysqli_prepare($db, 'SELECT year_count FROM academic_programs WHERE program_name = ? LIMIT 1');
        if (!$statement) {
            throw new RuntimeException('Unable to load the academic program duration.');
        }
        mysqli_stmt_bind_param($statement, 's', $program);
        mysqli_stmt_execute($statement);
        $row = mysqli_fetch_assoc(mysqli_stmt_get_result($statement));
        mysqli_stmt_close($statement);
        if ($row) {
            return (int)$row['year_count'];
        }
    }

    return studentProgramYearCountForCollege(studentProgramCollegeFromName($program), $program);
}

function ensureStudentProgramsTable(mysqli $db): void
{
    $create = "CREATE TABLE IF NOT EXISTS academic_programs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        program_name VARCHAR(100) NOT NULL UNIQUE,
        college_name VARCHAR(150) NOT NULL DEFAULT 'Unassigned',
        year_count TINYINT UNSIGNED NOT NULL DEFAULT 4,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    if (!mysqli_query($db, $create)) {
        throw new RuntimeException('Unable to prepare academic programs: ' . mysqli_error($db));
    }

    $collegeColumn = mysqli_query($db, "SHOW COLUMNS FROM academic_programs LIKE 'college_name'");
    if (!$collegeColumn) {
        throw new RuntimeException('Unable to check academic program college schema: ' . mysqli_error($db));
    }
    $hasCollegeColumn = mysqli_num_rows($collegeColumn) > 0;
    mysqli_free_result($collegeColumn);
    if (!$hasCollegeColumn && !mysqli_query($db, "ALTER TABLE academic_programs ADD COLUMN college_name VARCHAR(150) NOT NULL DEFAULT 'Unassigned' AFTER program_name")) {
        throw new RuntimeException('Unable to prepare academic program colleges: ' . mysqli_error($db));
    }

    $activeColumn = mysqli_query($db, "SHOW COLUMNS FROM academic_programs LIKE 'is_active'");
    if (!$activeColumn) {
        throw new RuntimeException('Unable to check academic program active status: ' . mysqli_error($db));
    }
    $hasActiveColumn = mysqli_num_rows($activeColumn) > 0;
    mysqli_free_result($activeColumn);
    if (!$hasActiveColumn && !mysqli_query($db, 'ALTER TABLE academic_programs ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER year_count')) {
        throw new RuntimeException('Unable to prepare academic program active status: ' . mysqli_error($db));
    }

    if (!mysqli_query($db, "CREATE TABLE IF NOT EXISTS academic_colleges (
        college_name VARCHAR(150) NOT NULL PRIMARY KEY
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4")) {
        throw new RuntimeException('Unable to prepare academic colleges: ' . mysqli_error($db));
    }
    $knownColleges = [
        'COLLEGE OF MARITIME EDUCATION (CME)',
        'COLLEGE OF ENGINEERING AND TECHNOLOGY (CET)',
        'COLLEGE OF TEACHER EDUCATION (CTE)',
        'COLLEGE OF ARTS, HUMANITIES AND SOCIAL SCIENCES (CAHSS)',
        'SCHOOL OF BUSINESS ADMINISTRATION (SBA)',
        'COLLEGE OF INFORMATION COMPUTING STUDIES (CICS)',
        'DEPARTMENT OF TECHNICAL EDUCATION (DTE)',
        'SENIOR HIGH SCHOOL (SHS)'
    ];
    $collegeInsert = mysqli_prepare($db, 'INSERT IGNORE INTO academic_colleges (college_name) VALUES (?)');
    if (!$collegeInsert) {
        throw new RuntimeException('Unable to prepare academic college migration.');
    }
    foreach ($knownColleges as $collegeName) {
        mysqli_stmt_bind_param($collegeInsert, 's', $collegeName);
        if (!mysqli_stmt_execute($collegeInsert)) {
            $error = mysqli_stmt_error($collegeInsert);
            mysqli_stmt_close($collegeInsert);
            throw new RuntimeException('Unable to add an academic college: ' . $error);
        }
    }
    mysqli_stmt_close($collegeInsert);

    if (!mysqli_query($db, "CREATE TABLE IF NOT EXISTS academic_program_migrations (
        migration_key VARCHAR(100) NOT NULL PRIMARY KEY,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4")) {
        throw new RuntimeException('Unable to prepare academic program migrations: ' . mysqli_error($db));
    }
    $catalogMigration = 'college_program_catalog_v1';
    $migrationCheck = mysqli_prepare($db, 'SELECT migration_key FROM academic_program_migrations WHERE migration_key = ? LIMIT 1');
    if (!$migrationCheck) {
        throw new RuntimeException('Unable to check academic program catalog migration.');
    }
    mysqli_stmt_bind_param($migrationCheck, 's', $catalogMigration);
    mysqli_stmt_execute($migrationCheck);
    $catalogAlreadySeeded = (bool)mysqli_fetch_assoc(mysqli_stmt_get_result($migrationCheck));
    mysqli_stmt_close($migrationCheck);
    if (!$catalogAlreadySeeded) {
        $catalog = [
            'COLLEGE OF MARITIME EDUCATION (CME)' => ['BS MARE'],
            'COLLEGE OF ENGINEERING AND TECHNOLOGY (CET)' => [
                'BS CE', 'BSIT PPE', 'BS AT', 'BS COMPTECH', 'BS ELECT', 'BS ELEXT',
                'BS RACT', 'BS MECHTECH', 'BSIT CT', 'BSIT DT', 'BSIT FT', 'BSIT GTT'
            ],
            'COLLEGE OF TEACHER EDUCATION (CTE)' => [
                'BEED', 'BSED ENGLISH', 'BSED MATH', 'BPED', 'BTVTED AUTO',
                'BTVTED CIVIL', 'BTVTED DRAFT', 'BTVTED ELECT', 'BTVTED ELEXT',
                'BTVTED GFD', 'BTVTED FSM', 'BTVTED HVAC', 'BTVTED WAFT',
                'BTLED HE', 'BTLED IA', 'BTLED ICT'
            ],
            'COLLEGE OF ARTS, HUMANITIES AND SOCIAL SCIENCES (CAHSS)' => [
                'BS DEVCOM', 'BFA-ID', 'BA FIL'
            ],
            'SCHOOL OF BUSINESS ADMINISTRATION (SBA)' => ['BS ENTREP', 'BS HM'],
            'COLLEGE OF INFORMATION COMPUTING STUDIES (CICS)' => ['BS INFOTECH'],
            'DEPARTMENT OF TECHNICAL EDUCATION (DTE)' => [
                'AIT AUTO', 'AIT ELECT', 'AIT ELEXT', 'AIT FOOD', 'AIT GARMENTS',
                'AIT RACT', 'TTE TDT', 'DT AUTO', 'DT CIVIL', 'DT ELECT', 'DT ELEXT',
                'DT FOOD', 'DT GARMENTS', 'DT HMT', 'DT IT', 'TITE WAFT'
            ],
            'SENIOR HIGH SCHOOL (SHS)' => [
                'GAS', 'STEM', 'TVL-AUTO', 'TVL-BREAD', 'TVL-ANIMATION', 'TVL-CSS',
                'TVL-COOK', 'TVL-ELECT', 'TVL-ELEXT', 'TVL-FOOD', 'TVL-FRONT',
                'TVL-DRAFT', 'TVL-DRESSMAKING'
            ]
        ];
        $catalogInsert = mysqli_prepare($db, 'INSERT IGNORE INTO academic_programs (program_name, college_name, year_count) VALUES (?, ?, ?)');
        if (!$catalogInsert) {
            throw new RuntimeException('Unable to prepare academic program catalog.');
        }
        foreach ($catalog as $collegeName => $programNames) {
            foreach ($programNames as $programName) {
                $yearCount = studentProgramYearCountForCollege($collegeName, $programName);
                mysqli_stmt_bind_param($catalogInsert, 'ssi', $programName, $collegeName, $yearCount);
                if (!mysqli_stmt_execute($catalogInsert)) {
                    $error = mysqli_stmt_error($catalogInsert);
                    mysqli_stmt_close($catalogInsert);
                    throw new RuntimeException('Unable to add a catalog program: ' . $error);
                }
            }
        }
        mysqli_stmt_close($catalogInsert);

        $migrationInsert = mysqli_prepare($db, 'INSERT INTO academic_program_migrations (migration_key) VALUES (?)');
        if (!$migrationInsert) {
            throw new RuntimeException('Unable to record academic program catalog migration.');
        }
        mysqli_stmt_bind_param($migrationInsert, 's', $catalogMigration);
        if (!mysqli_stmt_execute($migrationInsert)) {
            $error = mysqli_stmt_error($migrationInsert);
            mysqli_stmt_close($migrationInsert);
            throw new RuntimeException('Unable to record academic program catalog migration: ' . $error);
        }
        mysqli_stmt_close($migrationInsert);
    }

    $existingPrograms = mysqli_query(
        $db,
        "SELECT DISTINCT TRIM(course) AS program_name FROM users WHERE course IS NOT NULL AND TRIM(course) <> ''"
    );
    if (!$existingPrograms) {
        throw new RuntimeException('Unable to migrate existing student programs: ' . mysqli_error($db));
    }
    $insert = mysqli_prepare($db, 'INSERT IGNORE INTO academic_programs (program_name, college_name, year_count) VALUES (?, ?, ?)');
    if (!$insert) {
        throw new RuntimeException('Unable to prepare existing programs migration.');
    }
    while ($row = mysqli_fetch_assoc($existingPrograms)) {
        $programName = trim($row['program_name']);
        $collegeName = studentProgramCollegeFromName($programName);
        $yearCount = studentProgramYearCountForCollege($collegeName, $programName);
        mysqli_stmt_bind_param($insert, 'ssi', $programName, $collegeName, $yearCount);
        if (!mysqli_stmt_execute($insert)) {
            $error = mysqli_stmt_error($insert);
            mysqli_stmt_close($insert);
            mysqli_free_result($existingPrograms);
            throw new RuntimeException('Unable to migrate existing student program: ' . $error);
        }
    }
    mysqli_stmt_close($insert);
    mysqli_free_result($existingPrograms);

    $existingPrograms = mysqli_query($db, 'SELECT id, program_name, college_name, year_count FROM academic_programs');
    if (!$existingPrograms) {
        throw new RuntimeException('Unable to update academic program durations: ' . mysqli_error($db));
    }
    $updateProgram = mysqli_prepare($db, 'UPDATE academic_programs SET college_name = ?, year_count = ? WHERE id = ?');
    if (!$updateProgram) {
        mysqli_free_result($existingPrograms);
        throw new RuntimeException('Unable to prepare academic program duration updates.');
    }
    while ($row = mysqli_fetch_assoc($existingPrograms)) {
        $storedCollege = trim($row['college_name']);
        $collegeName = $storedCollege;
        if ($storedCollege === '' || $storedCollege === 'Unassigned') {
            $collegeName = studentProgramCollegeFromName($row['program_name']);
        }
        $yearCount = studentProgramYearCountForCollege($collegeName, $row['program_name']);
        if ($collegeName !== $storedCollege || $yearCount !== (int)$row['year_count']) {
            $programId = (int)$row['id'];
            mysqli_stmt_bind_param($updateProgram, 'sii', $collegeName, $yearCount, $programId);
            if (!mysqli_stmt_execute($updateProgram)) {
                $error = mysqli_stmt_error($updateProgram);
                mysqli_stmt_close($updateProgram);
                mysqli_free_result($existingPrograms);
                throw new RuntimeException('Unable to update academic program duration: ' . $error);
            }
            ensureStudentCollege($db, $collegeName);
        }
    }
    mysqli_stmt_close($updateProgram);
    mysqli_free_result($existingPrograms);
}

function getStudentPrograms(mysqli $db, bool $includeInactive = false): array
{
    $sql = 'SELECT id, program_name, college_name, year_count FROM academic_programs';
    if (!$includeInactive) $sql .= ' WHERE is_active = 1';
    $sql .= ' ORDER BY college_name, program_name';
    $result = mysqli_query($db, $sql);
    if (!$result) {
        throw new RuntimeException('Unable to load academic programs: ' . mysqli_error($db));
    }
    $programs = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $row['year_count'] = (int)$row['year_count'];
        $programs[] = $row;
    }
    mysqli_free_result($result);
    return $programs;
}

function getStudentColleges(mysqli $db): array
{
    $result = mysqli_query($db, 'SELECT college_name FROM academic_colleges ORDER BY college_name');
    if (!$result) {
        throw new RuntimeException('Unable to load academic colleges: ' . mysqli_error($db));
    }
    $colleges = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $colleges[] = $row['college_name'];
    }
    mysqli_free_result($result);
    return $colleges;
}

function ensureStudentCollege(mysqli $db, string $collegeName): void
{
    $statement = mysqli_prepare($db, 'INSERT IGNORE INTO academic_colleges (college_name) VALUES (?)');
    if (!$statement) {
        throw new RuntimeException('Unable to prepare academic college.');
    }
    mysqli_stmt_bind_param($statement, 's', $collegeName);
    if (!mysqli_stmt_execute($statement)) {
        $error = mysqli_stmt_error($statement);
        mysqli_stmt_close($statement);
        throw new RuntimeException('Unable to save academic college: ' . $error);
    }
    mysqli_stmt_close($statement);
}

function studentProgramIsConfigured(mysqli $db, string $program): bool
{
    $statement = mysqli_prepare($db, 'SELECT id FROM academic_programs WHERE program_name = ? AND is_active = 1 LIMIT 1');
    if (!$statement) {
        throw new RuntimeException('Unable to validate academic program.');
    }
    mysqli_stmt_bind_param($statement, 's', $program);
    mysqli_stmt_execute($statement);
    $configured = (bool)mysqli_fetch_assoc(mysqli_stmt_get_result($statement));
    mysqli_stmt_close($statement);
    return $configured;
}

function studentProgramYearLevels(string $program, ?mysqli $db = null): array
{
    $yearCount = studentProgramYearCount($program, $db);
    $yearLevels = [];
    for ($year = 1; $year <= $yearCount; $year++) {
        $suffix = $year === 1 ? 'st' : ($year === 2 ? 'nd' : ($year === 3 ? 'rd' : 'th'));
        $yearLevels[] = $year . $suffix . ' Year';
    }
    return $yearLevels;
}
