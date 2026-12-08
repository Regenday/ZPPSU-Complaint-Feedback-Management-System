
<?php
require_once __DIR__ . '/session_bootstrap.php';
require_once 'db.php';
require_once 'auth.php';
require_valid_csrf();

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

function verify_password($password, $stored_password)
{
    $stored_password = (string) $stored_password;

    // First check modern password_hash() values.
    if (password_verify($password, $stored_password)) {
        return true;
    }

    // Backward compatibility for existing legacy plaintext accounts.
    // A successful legacy login is upgraded to a password hash below.
    $info = password_get_info($stored_password);
    $isPasswordHash = !empty($info['algo'])
        || strpos($stored_password, '$2y$') === 0
        || strpos($stored_password, '$2a$') === 0
        || strpos($stored_password, '$argon2') === 0;

    return !$isPasswordHash && hash_equals($stored_password, (string) $password);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username === '' || $password === '') {
        $error = "Please enter your username and password.";
    } else {
        $stmt = mysqli_prepare(
            $db,
            "SELECT id, full_name, username, password, role, account_status,
                    course, year_level, section, department_id
             FROM users WHERE username = ? LIMIT 1"
        );

        mysqli_stmt_bind_param($stmt, "s", $username);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $user = mysqli_fetch_assoc($result);

        if (
            $user &&
            verify_password($password, $user['password']) &&
            $user['account_status'] === 'active'
        ) {
            if (password_get_info($user['password'])['algo'] === 0) {
                $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                $updatePassword = mysqli_prepare($db, "UPDATE users SET password = ? WHERE id = ?");
                mysqli_stmt_bind_param($updatePassword, "si", $hashedPassword, $user['id']);
                mysqli_stmt_execute($updatePassword);
                mysqli_stmt_close($updatePassword);
            }

            session_regenerate_id(true);

            $_SESSION['user_id'] = $user['id'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['course'] = $user['course'] ?: '';
            $_SESSION['year_level'] = $user['year_level'] ?: '';
            $_SESSION['section'] = $user['section'] ?: '';
            $_SESSION['department_id'] = $user['department_id'];

            if ($user['role'] === 'student') {
                header("Location: user/dashboard.php");
            } elseif ($user['role'] === 'admin') {
                header("Location: admin/dashboard.php");
            } elseif ($user['role'] === 'department') {
                header("Location: department/dashboard.php");
            } else {
                session_destroy();
                exit("Invalid account role.");
            }
            exit;
        } else {
            $error = "Incorrect username or password. Please try again.";
        }

        mysqli_stmt_close($stmt);
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | Complaint and Feedback System</title>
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
            align-items: center;
            justify-content: center;
            padding: 25px 15px;
        }

        .auth-container {
            width: 100%;
            max-width: 430px;
        }

        .auth-brand {
            text-align: center;
            margin-bottom: 25px;
        }

        .auth-logo {
            width: 65px;
            height: 65px;
            object-fit: contain;
            border-radius: 50%;
            margin-bottom: 12px;
        }

        .auth-brand h1 {
            color: #122e50;
            font-size: 24px;
            letter-spacing: 1px;
            margin: 0 0 6px;
        }

        .auth-brand p {
            color: #53677f;
            font-size: 13px;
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
            padding: 25px;
            border-bottom: 1px solid #e9edf2;
            text-align: center;
        }

        .auth-heading span {
            color: #80570d;
            font-size: 12px;
            letter-spacing: 1.4px;
            font-weight: 800;
        }

        .auth-heading h2 {
            color: #142f50;
            font-size: 25px;
            font-weight: 600;
            margin: 10px 0 7px;
        }

        .auth-heading p {
            color: #53677f;
            font-size: 14px;
            margin: 0;
        }

        .auth-form {
            padding: 25px;
        }

        .auth-field {
            margin-bottom: 19px;
        }

        .auth-field label {
            display: block;
            font-size: 14px;
            font-weight: 700;
            color: #25405e;
            margin-bottom: 9px;
        }

        .auth-field input {
            width: 100%;
            height: 45px;
            border: 1px solid #d7e0e9;
            border-radius: 9px;
            background: #fbfcfd;
            color: #29415d;
            padding: 0 13px;
            font-family: inherit;
            font-size: 16px;
            outline: none;
        }

        .auth-field input:focus {
            border-color: #31577f;
            box-shadow: 0 0 0 3px rgba(49,87,127,.18);
        }

        .auth-submit {
            width: 100%;
            min-height: 45px;
            border: none;
            border-radius: 9px;
            background: #142f51;
            color: white;
            font-family: inherit;
            font-size: 15px;
            font-weight: 700;
            cursor: pointer;
            margin-top: 5px;
            box-shadow: 0 5px 14px rgba(20,47,81,.13);
        }

        .auth-submit:hover {
            background: #294b70;
        }

        .auth-error {
            background: #fff0ef;
            color: #c0392b;
            border: 1px solid #f2ceca;
            border-radius: 8px;
            padding: 11px;
            font-size: 14px;
            margin-bottom: 18px;
        }

        .auth-footer {
            text-align: center;
            padding: 18px;
            border-top: 1px solid #e9edf2;
            color: #53677f;
            font-size: 13px;
        }

        .auth-footer a {
            color: #b17b17;
            font-weight: 700;
            text-decoration: none;
        }

        .auth-footer a:hover {
            text-decoration: underline;
        }

        .auth-note {
            text-align: center;
            margin-top: 20px;
            color: #53677f;
            font-size: 12px;
        }

        .auth-submit:focus-visible,
        .auth-footer a:focus-visible {
            outline: 3px solid #d59b24;
            outline-offset: 3px;
        }

        @media(max-width: 480px) {
            .auth-form,
            .auth-heading {
                padding: 20px;
            }

            .auth-brand h1 {
                font-size: 18px;
            }
        }
    </style>
</head>

<body>

<div class="auth-container">

    <div class="auth-brand">
        <!-- Replace this path with your actual logo path -->
        <img src="user/img/logo.jpg" alt="ZPPSU Logo" class="auth-logo">

        <h1>COMPLAINT AND FEEDBACK SYSTEM</h1>
        <p>Your complaints and feedback are heard.</p>
    </div>

    <div class="auth-card">

        <div class="auth-heading">
            <span>WELCOME BACK</span>
            <h2>Sign In</h2>
            <p>Enter your account credentials to continue.</p>
        </div>

        <form method="POST" action="" class="auth-form">
            <?= csrf_field() ?>

            <?php if ($error !== ''): ?>
                <div class="auth-error">
                    <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>

            <div class="auth-field">
                <label for="username">Username</label>
                <input
                    type="text"
                    id="username"
                    name="username"
                    placeholder="Enter your username"
                    value="<?= htmlspecialchars($_POST['username'] ?? '') ?>"
                    required
                    autocomplete="username"
                >
            </div>

            <div class="auth-field">
                <label for="password">Password</label>
                <input
                    type="password"
                    id="password"
                    name="password"
                    placeholder="Enter your password"
                    required
                    autocomplete="current-password"
                >
            </div>

            <button type="submit" class="auth-submit">
                SIGN IN
            </button>

        </form>

        <div class="auth-footer">
            Don't have an account?
            <a href="register.php">Create an account</a>
        </div>

    </div>

    <div class="auth-note">
        © <?= date('Y') ?> Complaint and Feedback System
    </div>

</div>

</body>
</html>
