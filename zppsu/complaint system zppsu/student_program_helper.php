<?php

function studentProgramYearCount(string $program, ?mysqli $db = null): int
{
    $program = trim($program);
    if (studentProgramIsFixedThreeYear($program)) {
        return 3;
    }
    if ($program !== '' && $db !== null) {
        $statement = mysqli_prepare($db, 'SELECT year_count FROM academic_programs WHERE program_name = ? LIMIT 1');
        if ($statement) {
            mysqli_stmt_bind_param($statement, 's', $program);
            mysqli_stmt_execute($statement);
            $row = mysqli_fetch_assoc(mysqli_stmt_get_result($statement));
            mysqli_stmt_close($statement);
            if ($row) {
                return (int)$row['year_count'];
            }
        }
    }

    $normalized = strtoupper($program);
    if (preg_match('/\b5[\s-]*YEAR(?:S)?\b/', $normalized)) {
        return 5;
    }
    return 4;
}

function studentProgramIsFixedThreeYear(string $program): bool
{
    return (bool)preg_match('/^(?:DT(?:\b|$)|DIPLOMA IN TECHNOLOGY\b)/i', trim($program));
}

function ensureStudentProgramsTable(mysqli $db): void
{
    $create = "CREATE TABLE IF NOT EXISTS academic_programs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        program_name VARCHAR(100) NOT NULL UNIQUE,
        year_count TINYINT UNSIGNED NOT NULL DEFAULT 4,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    if (!mysqli_query($db, $create)) {
        throw new RuntimeException('Unable to prepare academic programs: ' . mysqli_error($db));
    }

    $existingPrograms = mysqli_query(
        $db,
        "SELECT DISTINCT TRIM(course) AS program_name FROM users WHERE course IS NOT NULL AND TRIM(course) <> ''"
    );
    if (!$existingPrograms) {
        throw new RuntimeException('Unable to migrate existing student programs: ' . mysqli_error($db));
    }
    $insert = mysqli_prepare($db, 'INSERT IGNORE INTO academic_programs (program_name, year_count) VALUES (?, ?)');
    if (!$insert) {
        throw new RuntimeException('Unable to prepare existing programs migration.');
    }
    while ($row = mysqli_fetch_assoc($existingPrograms)) {
        $programName = trim($row['program_name']);
        $yearCount = studentProgramYearCount($programName);
        mysqli_stmt_bind_param($insert, 'si', $programName, $yearCount);
        if (!mysqli_stmt_execute($insert)) {
            $error = mysqli_stmt_error($insert);
            mysqli_stmt_close($insert);
            mysqli_free_result($existingPrograms);
            throw new RuntimeException('Unable to migrate existing student program: ' . $error);
        }
    }
    mysqli_stmt_close($insert);
    mysqli_free_result($existingPrograms);

    $defaultProgram = 'DT';
    $defaultYears = 3;
    $insertDefault = mysqli_prepare($db, 'INSERT IGNORE INTO academic_programs (program_name, year_count) VALUES (?, ?)');
    if (!$insertDefault) {
        throw new RuntimeException('Unable to prepare the DT program.');
    }
    mysqli_stmt_bind_param($insertDefault, 'si', $defaultProgram, $defaultYears);
    if (!mysqli_stmt_execute($insertDefault)) {
        mysqli_stmt_close($insertDefault);
        throw new RuntimeException('Unable to add the DT program.');
    }
    mysqli_stmt_close($insertDefault);
    if (!mysqli_query($db, "UPDATE academic_programs SET year_count = 3 WHERE UPPER(TRIM(program_name)) = 'DT' OR UPPER(TRIM(program_name)) LIKE 'DT %' OR UPPER(TRIM(program_name)) LIKE 'DIPLOMA IN TECHNOLOGY%'")) {
        throw new RuntimeException('Unable to enforce the DT program duration: ' . mysqli_error($db));
    }
}

function getStudentPrograms(mysqli $db): array
{
    $result = mysqli_query($db, 'SELECT id, program_name, year_count FROM academic_programs ORDER BY program_name');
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

function studentProgramIsConfigured(mysqli $db, string $program): bool
{
    $statement = mysqli_prepare($db, 'SELECT id FROM academic_programs WHERE program_name = ? LIMIT 1');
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
