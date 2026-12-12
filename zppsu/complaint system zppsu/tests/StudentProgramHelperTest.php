<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../student_program_helper.php';

final class StudentProgramHelperTest extends TestCase
{
    private mysqli $db;

    protected function setUp(): void
    {
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        $this->db = new mysqli('localhost', 'root', '', 'zppsu_complaint_test');
        $this->db->set_charset('utf8mb4');

        $database = $this->db->query('SELECT DATABASE() AS db_name')->fetch_assoc()['db_name'] ?? '';
        if ($database !== 'zppsu_complaint_test') {
            throw new RuntimeException('Safety stop: tests must use zppsu_complaint_test.');
        }
    }

    protected function tearDown(): void
    {
        if (isset($this->db) && $this->db instanceof mysqli) {
            $this->db->close();
        }
    }

    public function testProgramDurationUsesCollegeAndProgramRules(): void
    {
        $cases = [
            ['SENIOR HIGH SCHOOL (SHS)', 'GAS', 2],
            ['SHS', 'STEM', 2],
            ['DEPARTMENT OF TECHNICAL EDUCATION (DTE)', 'DT AUTO', 3],
            ['DTE', 'AIT AUTO', 2],
            ['DTE', '2-YEAR ASSOCIATE IN IT', 2],
            ['COLLEGE OF ENGINEERING AND TECHNOLOGY (CET)', 'BS CE', 4],
        ];

        foreach ($cases as [$college, $program, $expectedYears]) {
            $this->assertSame($expectedYears, studentProgramYearCountForCollege($college, $program));
        }
    }

    public function testProgramNamesMapToTheirCollegesOrRemainUnassigned(): void
    {
        $cases = [
            ['BS MARE', 'COLLEGE OF MARITIME EDUCATION (CME)'],
            ['BS CE', 'COLLEGE OF ENGINEERING AND TECHNOLOGY (CET)'],
            ['BEED', 'COLLEGE OF TEACHER EDUCATION (CTE)'],
            ['BS DEVCOM', 'COLLEGE OF ARTS, HUMANITIES AND SOCIAL SCIENCES (CAHSS)'],
            ['BS ENTREP', 'SCHOOL OF BUSINESS ADMINISTRATION (SBA)'],
            ['BS INFOTECH', 'COLLEGE OF INFORMATION COMPUTING STUDIES (CICS)'],
            ['AIT AUTO', 'DEPARTMENT OF TECHNICAL EDUCATION (DTE)'],
            ['GAS', 'SENIOR HIGH SCHOOL (SHS)'],
            ['Unknown Program', 'Unassigned'],
        ];

        foreach ($cases as [$program, $expectedCollege]) {
            $this->assertSame($expectedCollege, studentProgramCollegeFromName($program));
        }
    }

    public function testProgramQueriesFilterInactiveRecordsAndProvideYearLevels(): void
    {
        $this->db->query("CREATE TEMPORARY TABLE academic_programs (
            id INT NOT NULL PRIMARY KEY,
            program_name VARCHAR(100) NOT NULL UNIQUE,
            college_name VARCHAR(150) NOT NULL,
            year_count TINYINT UNSIGNED NOT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $this->db->query("INSERT INTO academic_programs (id, program_name, college_name, year_count, is_active) VALUES
            (1, 'Z Program', 'College B', 3, 1),
            (2, 'A Program', 'College A', 2, 1),
            (3, 'Archived Program', 'College A', 4, 0)");
        $this->db->query('CREATE TEMPORARY TABLE academic_colleges (college_name VARCHAR(150) NOT NULL PRIMARY KEY)');
        $this->db->query("INSERT INTO academic_colleges (college_name) VALUES ('College B'), ('College A')");

        $this->assertSame([
            ['id' => '2', 'program_name' => 'A Program', 'college_name' => 'College A', 'year_count' => 2],
            ['id' => '1', 'program_name' => 'Z Program', 'college_name' => 'College B', 'year_count' => 3],
        ], getStudentPrograms($this->db));
        $this->assertCount(3, getStudentPrograms($this->db, true));
        $this->assertSame(['College A', 'College B'], getStudentColleges($this->db));
        $this->assertTrue(studentProgramIsConfigured($this->db, 'A Program'));
        $this->assertFalse(studentProgramIsConfigured($this->db, 'Archived Program'));
        $this->assertFalse(studentProgramIsConfigured($this->db, 'Missing Program'));
        $this->assertSame(2, studentProgramYearCount('A Program', $this->db));
        $this->assertSame(4, studentProgramYearCount(' BSED ENGLISH ', $this->db));
        $this->assertSame([
            '1st Year',
            '2nd Year',
            '3rd Year',
        ], studentProgramYearLevels('Z Program', $this->db));
        $this->assertSame(['1st Year', '2nd Year'], studentProgramYearLevels('AIT AUTO'));

        ensureStudentCollege($this->db, 'College A');
        ensureStudentCollege($this->db, 'New College');
        $result = $this->db->query("SELECT COUNT(*) AS total FROM academic_colleges WHERE college_name = 'College A'");
        $this->assertSame(1, (int) $result->fetch_assoc()['total']);
        $this->assertContains('New College', getStudentColleges($this->db));
    }

    public function testProgramSchemaAddsActiveFlagToLegacyTables(): void
    {
        $existingTables = $this->db->query(
            "SELECT TABLE_NAME FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME IN ('academic_programs', 'academic_colleges', 'academic_program_migrations')"
        );
        $this->assertSame(
            0,
            $existingTables->num_rows,
            'The test database already has persistent academic-program tables; refusing to alter them.'
        );

        $this->db->query("CREATE TABLE academic_programs (
            id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            program_name VARCHAR(100) NOT NULL UNIQUE,
            year_count TINYINT UNSIGNED NOT NULL DEFAULT 4
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $this->db->query('CREATE TEMPORARY TABLE users (id INT NOT NULL PRIMARY KEY, course VARCHAR(100) NULL)');
        $this->db->query("INSERT INTO academic_programs (program_name, year_count) VALUES ('BS MARE', 1)");

        try {
            ensureStudentProgramsTable($this->db);

            $activeColumn = $this->db->query("SHOW COLUMNS FROM academic_programs LIKE 'is_active'");
            $this->assertSame(1, $activeColumn->num_rows);
            $program = $this->db->query("SELECT college_name, year_count, is_active FROM academic_programs WHERE program_name = 'BS MARE'")->fetch_assoc();
            $this->assertSame('COLLEGE OF MARITIME EDUCATION (CME)', $program['college_name']);
            $this->assertSame(4, (int) $program['year_count']);
            $this->assertSame(1, (int) $program['is_active']);
        } finally {
            $this->db->query('DROP TABLE IF EXISTS academic_program_migrations');
            $this->db->query('DROP TABLE IF EXISTS academic_colleges');
            $this->db->query('DROP TABLE IF EXISTS academic_programs');
        }
    }

    public function testProgramSchemaIncludesActiveFlagAndSeedsExistingCourses(): void
    {
        $existingTables = $this->db->query(
            "SELECT TABLE_NAME FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME IN ('academic_programs', 'academic_colleges', 'academic_program_migrations')"
        );
        $this->assertSame(
            0,
            $existingTables->num_rows,
            'The test database already has persistent academic-program tables; refusing to alter them.'
        );

        $this->db->query('CREATE TEMPORARY TABLE users (id INT NOT NULL PRIMARY KEY, course VARCHAR(100) NULL)');
        $this->db->query("INSERT INTO users (id, course) VALUES (1, 'BSED ENGLISH')");

        try {
            ensureStudentProgramsTable($this->db);

            $activeColumn = $this->db->query("SHOW COLUMNS FROM academic_programs LIKE 'is_active'");
            $this->assertSame(1, $activeColumn->num_rows);
            $this->assertTrue(studentProgramIsConfigured($this->db, 'BSED ENGLISH'));

            $programs = getStudentPrograms($this->db);
            $this->assertNotEmpty($programs);
            $englishProgram = array_values(array_filter(
                $programs,
                static fn(array $program): bool => $program['program_name'] === 'BSED ENGLISH'
            ));
            $this->assertCount(1, $englishProgram);
            $this->assertSame('COLLEGE OF TEACHER EDUCATION (CTE)', $englishProgram[0]['college_name']);
            $this->assertSame(4, $englishProgram[0]['year_count']);

            ensureStudentProgramsTable($this->db);
            $count = $this->db->query("SELECT COUNT(*) AS total FROM academic_programs WHERE program_name = 'BSED ENGLISH'");
            $this->assertSame(1, (int) $count->fetch_assoc()['total']);
        } finally {
            $this->db->query('DROP TABLE IF EXISTS academic_program_migrations');
            $this->db->query('DROP TABLE IF EXISTS academic_colleges');
            $this->db->query('DROP TABLE IF EXISTS academic_programs');
        }
    }

    public function testProgramLookupHelpersReportMissingTableErrors(): void
    {
        mysqli_report(MYSQLI_REPORT_OFF);

        try {
            $this->assertRuntimeException(fn() => studentProgramYearCount('Missing Program', $this->db));
            $this->assertRuntimeException(fn() => getStudentPrograms($this->db));
            $this->assertRuntimeException(fn() => getStudentColleges($this->db));
            $this->assertRuntimeException(fn() => ensureStudentCollege($this->db, 'Missing College'));
            $this->assertRuntimeException(fn() => studentProgramIsConfigured($this->db, 'Missing Program'));
        } finally {
            mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        }
    }

    public function testEnsureStudentCollegeReportsRejectedInsert(): void
    {
        $this->db->query("CREATE TEMPORARY TABLE academic_colleges (
            college_name VARCHAR(150) NOT NULL PRIMARY KEY,
            CONSTRAINT reject_blocked_college CHECK (college_name <> 'Blocked College')
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        mysqli_report(MYSQLI_REPORT_OFF);

        try {
            $this->assertRuntimeException(fn() => ensureStudentCollege($this->db, 'Blocked College'));
        } finally {
            mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        }
    }

    private function assertRuntimeException(callable $operation): void
    {
        try {
            $operation();
            self::fail('Expected a RuntimeException.');
        } catch (RuntimeException $error) {
            self::assertNotSame('', $error->getMessage());
        }
    }
}
