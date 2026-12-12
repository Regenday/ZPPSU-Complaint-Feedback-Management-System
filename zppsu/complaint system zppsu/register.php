
<?php
session_start();
require_once 'db.php'; require_once 'auth.php';
require_once 'student_program_helper.php';
ensureStudentProgramsTable($db);
$programs = getStudentPrograms($db);

if (isset($_SESSION['user_id'])) {
    if ($_SESSION['role'] === 'student') {
        header("Location: user/dashboard.php");
    } elseif ($_SESSION['role'] === 'admin') {
        header("Location: admin/dashboard.php");
    } elseif ($_SESSION['role'] === 'department') {
        header("Location: department/dashboard.php");
    }
    exit;
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf();
    $student_number = trim($_POST['student_number'] ?? '');
    $full_name = trim($_POST['full_name'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $course = trim($_POST['course'] ?? '');
    $year_level = trim($_POST['year_level'] ?? '');
    $section = trim($_POST['section'] ?? '');
    $phone_number = trim($_POST['phone_number'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    if (
        $student_number === '' || $full_name === '' ||
        $username === '' || $email === '' || $course === '' ||
        $year_level === '' || $section === '' ||
        $phone_number === '' || $password === '' ||
        $confirm_password === ''
    ) {
        $error = "Please complete all fields.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    } elseif ($password !== $confirm_password) {
        $error = "Passwords do not match.";
    } elseif (strlen($password) < 8) {
        $error = "Password must contain at least 8 characters.";
    } elseif (!studentProgramIsConfigured($db, $course) || !in_array($year_level, studentProgramYearLevels($course, $db), true)) {
        $error = "Please select a year level applicable to your program.";
    } else {
        $check = mysqli_prepare(
            $db,
            "SELECT id FROM users
             WHERE student_number = ? OR username = ? OR email = ?
             LIMIT 1"
        );

        mysqli_stmt_bind_param(
            $check,
            "sss",
            $student_number,
            $username,
            $email
        );

        mysqli_stmt_execute($check);
        $existing = mysqli_stmt_get_result($check);

        if (mysqli_num_rows($existing) > 0) {
            $error = "Student number, username, or email is already registered.";
        } else {
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);

            $insert = mysqli_prepare(
                $db,
                "INSERT INTO users
                (student_number, full_name, username, email, password,
                 course, year_level, section, phone_number, role)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'student')"
            );

            mysqli_stmt_bind_param(
                $insert,
                "sssssssss",
                $student_number,
                $full_name,
                $username,
                $email,
                $hashed_password,
                $course,
                $year_level,
                $section,
                $phone_number
            );

            if (mysqli_stmt_execute($insert)) {
                $new_user_id = mysqli_insert_id($db);

                $settings = mysqli_prepare(
                    $db,
                    "INSERT INTO user_settings (user_id) VALUES (?)"
                );

                mysqli_stmt_bind_param($settings, "i", $new_user_id);
                mysqli_stmt_execute($settings);
                mysqli_stmt_close($settings);

                $success = "Registration successful! You can now log in.";
            } else {
                $error = "Registration failed. Please try again.";
            }

            mysqli_stmt_close($insert);
        }

        mysqli_stmt_close($check);
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Registration | Complaint and Feedback System</title>
    <link rel="stylesheet" href="css/style.css">

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            min-height: 100vh;
            background: #f3f5f8;
            color: #142d4c;
            font-family: 'Inter', Arial, sans-serif;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 30px 15px;
        }

        .auth-container {
            width: 100%;
            max-width: 650px;
        }

        .auth-brand {
            text-align: center;
            margin-bottom: 23px;
        }

        .auth-logo {
            width: 58px;
            height: 58px;
            object-fit: contain;
            border-radius: 50%;
            margin-bottom: 10px;
        }

        .auth-brand h1 {
            color: #122e50;
            font-size: 20px;
            letter-spacing: 1px;
            margin: 0 0 6px;
        }

        .auth-brand p {
            color: #899bb0;
            font-size: 9px;
            letter-spacing: 1.5px;
            font-weight: 700;
            margin: 0;
        }

        .auth-card {
            background: #fff;
            border: 1px solid #dce4ec;
            border-radius: 13px;
            overflow: hidden;
            box-shadow: 0 8px 25px rgba(20,47,81,.06);
        }

        .auth-heading {
            padding: 23px 25px;
            border-bottom: 1px solid #e9edf2;
        }

        .auth-heading span {
            color: #b17b17;
            font-size: 9px;
            letter-spacing: 1.4px;
            font-weight: 800;
        }

        .auth-heading h2 {
            color: #142f50;
            font-size: 21px;
            margin: 9px 0 7px;
        }

        .auth-heading p {
            color: #8b9cb0;
            font-size: 10px;
            margin: 0;
        }

        .auth-form {
            padding: 23px 25px;
        }

        .auth-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0 17px;
        }

        .auth-field {
            margin-bottom: 16px;
        }

        .auth-hint {
            display: block;
            color: #8293a8;
            font-size: 9px;
            line-height: 1.5;
            margin-top: 6px;
        }

        .auth-field label {
            display: block;
            font-size: 10px;
            font-weight: 700;
            color: #25405e;
            margin-bottom: 8px;
        }

        .auth-field input,
        .auth-field select {
            width: 100%;
            height: 42px;
            border: 1px solid #d7e0e9;
            border-radius: 9px;
            background: #fbfcfd;
            color: #29415d;
            padding: 0 12px;
            font-family: inherit;
            font-size: 11px;
            outline: none;
        }

        .auth-field input:focus,
        .auth-field select:focus {
            border-color: #31577f;
        }

        .auth-submit {
            width: 100%;
            min-height: 44px;
            border: none;
            border-radius: 9px;
            background: #142f51;
            color: white;
            font-family: inherit;
            font-size: 11px;
            font-weight: 700;
            cursor: pointer;
            margin-top: 5px;
            box-shadow: 0 5px 14px rgba(20,47,81,.13);
        }

        .auth-submit:hover {
            background: #294b70;
        }

        .auth-error,
        .auth-success {
            padding: 11px;
            border-radius: 8px;
            font-size: 10px;
            margin-bottom: 17px;
        }

        .auth-error {
            background: #fff0ef;
            color: #c0392b;
            border: 1px solid #f2ceca;
        }

        .auth-success {
            background: #eef9f3;
            color: #287a59;
            border: 1px solid #ccebd9;
        }

        .auth-footer {
            text-align: center;
            padding: 17px;
            border-top: 1px solid #e9edf2;
            color: #8b9cb0;
            font-size: 10px;
        }

        .auth-footer a {
            color: #b17b17;
            font-weight: 700;
            text-decoration: none;
        }

        .auth-footer a:hover {
            text-decoration: underline;
        }

        @media(max-width: 550px) {
            .auth-grid {
                grid-template-columns: 1fr;
            }

            .auth-form,
            .auth-heading {
                padding: 19px;
            }

            .auth-brand h1 {
                font-size: 17px;
            }
        }
    </style>
</head>

<body>

<div class="auth-container">

    <div class="auth-brand">
        <img src="user/img/logo.jpg" alt="ZPPSU Logo" class="auth-logo">
        <h1>COMPLAINT AND FEEDBACK SYSTEM</h1>
        <p>Your complaints and feedback are heard.</p>
    </div>

    <div class="auth-card">

        <div class="auth-heading">
            <span>STUDENT ACCOUNT</span>
            <h2>Create an Account</h2>
            <p>Register your student information to get started.</p>
        </div>

        <form method="POST" action="" class="auth-form"><?php echo csrf_field(); ?>

            <?php if ($error !== ''): ?>
                <div class="auth-error">
                    <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>

            <?php if ($success !== ''): ?>
                <div class="auth-success">
                    <?= htmlspecialchars($success) ?>
                    <a href="index.php">Sign in here</a>
                </div>
            <?php endif; ?>

            <div class="auth-grid">

                <div class="auth-field">
                    <label>Student Number</label>
                    <input type="text" name="student_number"
                        placeholder="Enter student number"
                        value="<?= htmlspecialchars($_POST['student_number'] ?? '') ?>"
                        required>
                </div>

                <div class="auth-field">
                    <label>Full Name</label>
                    <input type="text" name="full_name"
                        placeholder="Enter full name"
                        value="<?= htmlspecialchars($_POST['full_name'] ?? '') ?>"
                        required>
                </div>

                <div class="auth-field">
                    <label for="username">Username (used to log in)</label>
                    <input type="text" name="username"
                        id="username"
                        placeholder="Choose a username"
                        value="<?= htmlspecialchars($_POST['username'] ?? '') ?>"
                        autocomplete="username"
                        required>
                    <small class="auth-hint">Use this username when signing in; it is not your full name or email address.</small>
                </div>

                <div class="auth-field">
                    <label>Email Address</label>
                    <input type="email" name="email"
                        placeholder="Enter email address"
                        value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                        required>
                </div>

                <div class="auth-field">
                    <label for="course">Program</label>
                    <select name="course" id="course" required>
                        <option value="">Select program</option>
                        <?php foreach ($programs as $program): ?>
                            <option value="<?= htmlspecialchars($program['program_name'], ENT_QUOTES, 'UTF-8') ?>"
                                data-years="<?= (int)$program['year_count'] ?>"
                                <?= ($_POST['course'] ?? '') === $program['program_name'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($program['program_name'] . ' - ' . $program['college_name'], ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="auth-field">
                    <label for="year_level">Year Level</label>
                    <select name="year_level" id="year_level" required disabled>
                        <option value="">Select a program first</option>
                        <?php foreach (studentProgramYearLevels($_POST['course'] ?? '', $db) as $level): ?>
                            <option value="<?= htmlspecialchars($level, ENT_QUOTES, 'UTF-8') ?>" <?= ($_POST['year_level'] ?? '') === $level ? 'selected' : '' ?>><?= htmlspecialchars($level, ENT_QUOTES, 'UTF-8') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="auth-field">
                    <label>Section</label>
                    <input type="text" name="section"
                        placeholder="Enter section"
                        value="<?= htmlspecialchars($_POST['section'] ?? '') ?>"
                        required>
                </div>

                <div class="auth-field">
                    <label>Phone Number</label>
                    <input type="tel" name="phone_number"
                        placeholder="09XXXXXXXXX"
                        value="<?= htmlspecialchars($_POST['phone_number'] ?? '') ?>"
                        required>
                </div>

                <div class="auth-field">
                    <label>Password</label>
                    <input type="password" name="password"
                        placeholder="Minimum 8 characters"
                        minlength="8" required
                        autocomplete="new-password">
                </div>

                <div class="auth-field">
                    <label>Confirm Password</label>
                    <input type="password" name="confirm_password"
                        placeholder="Confirm password"
                        minlength="8" required
                        autocomplete="new-password">
                </div>

            </div>

            <button type="submit" class="auth-submit">
                CREATE STUDENT ACCOUNT
            </button>

        </form>

        <div class="auth-footer">
            Already have an account?
            <a href="index.php">Sign in</a>
        </div>

    </div>

</div>

<script>
(() => {
    const program = document.getElementById('course');
    const yearLevel = document.getElementById('year_level');
    const selectedYear = <?= json_encode($_POST['year_level'] ?? '') ?>;

    function updateYearLevels() {
        const value = program.value.trim();
        const selectedProgram = program.options[program.selectedIndex];
        const count = selectedProgram ? Number(selectedProgram.dataset.years || 0) : 0;

        const currentValue = yearLevel.value || selectedYear;
        yearLevel.replaceChildren(new Option(value ? 'Select year level' : 'Select a program first', ''));
        for (let year = 1; year <= count; year++) {
            const suffix = year === 1 ? 'st' : year === 2 ? 'nd' : year === 3 ? 'rd' : 'th';
            const option = new Option(`${year}${suffix} Year`, `${year}${suffix} Year`);
            yearLevel.add(option);
        }

        yearLevel.disabled = value === '';
        yearLevel.value = [...yearLevel.options].some(option => option.value === currentValue) ? currentValue : '';
    }

    program.addEventListener('input', updateYearLevels);
    program.addEventListener('change', updateYearLevels);
    updateYearLevels();
})();
</script>

</body>
</html>
