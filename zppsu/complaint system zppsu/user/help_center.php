
<?php
session_start();
require_once '../auth.php';

require_login('student');

$username = $_SESSION['username'];
$initials = strtoupper(substr($username, 0, 1)) . 'S';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Help Center | Complaint and Feedback System</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="css/style.css">

<style>
.hc-page {font-family:Inter,sans-serif;background:#f3f5f8;color:#142f50;min-height:100vh}
.hc-page * {box-sizing:border-box}
.hc-sidebar {position:fixed;inset:0 auto 0 0;width:250px;background:#122e50;color:white;padding:27px 18px 20px;z-index:100;display:flex;flex-direction:column;overflow-y:auto}
.hc-brand {display:flex;align-items:center;gap:13px;padding:0 10px;margin-bottom:42px}
.hc-logo {width:42px;height:42px;object-fit:contain;border-radius:50%;flex-shrink:0}
.hc-brand h2 {font-size:18px;letter-spacing:1px;margin:0 0 5px}
.hc-brand span {color:#91a6bf;font-size:9px;letter-spacing:1.5px;font-weight:700}
.hc-menu-label {color:#7189a5;font-size:9px;font-weight:800;letter-spacing:1.4px;padding:0 14px;margin-bottom:13px}
.hc-nav {display:flex;flex-direction:column;gap:5px}
.hc-nav a {display:flex;align-items:center;gap:13px;padding:14px 13px;min-height:45px;border-radius:9px;text-decoration:none;color:#b6c5d7;font-size:12px;font-weight:600}
.hc-nav a:hover,.hc-nav a.active {background:#294566;color:white}
.hc-nav a.active {border-left:3px solid #edb936;padding-left:10px}
.hc-nav-icon {width:20px;font-size:18px;text-align:center}
.hc-support-label {margin-top:34px}
.hc-help-box {margin-top:auto;padding:17px;border:1px solid #36516f;background:rgba(255,255,255,.055);border-radius:13px}
.hc-help-box h4 {font-size:12px;margin:0 0 8px}
.hc-help-box p {font-size:10px;color:#9eb0c5;line-height:1.7;margin:0}
.hc-help-icon {width:33px;height:33px;display:grid;place-items:center;color:#eab73d;background:#344d68;border-radius:9px;margin-bottom:14px}
.hc-main {margin-left:250px;min-height:100vh}
.hc-topbar {height:70px;background:white;border-bottom:1px solid #e0e6ed;display:flex;align-items:center;justify-content:space-between;padding:0 34px;position:sticky;top:0;z-index:50}
.hc-top-title span {display:block;font-size:9px;color:#899bb0;letter-spacing:.8px;font-weight:700;margin-bottom:5px}
.hc-top-title h3 {font-size:14px;margin:0}
.hc-top-right {display:flex;align-items:center;gap:13px}
.hc-search {width:250px;height:39px;border:1px solid #dce4ec;border-radius:9px;display:flex;align-items:center;gap:10px;padding:0 12px;color:#8294a9}
.hc-search input {width:100%;min-width:0;border:0;outline:0;font-family:inherit;font-size:10px}
.hc-notify {width:39px;height:39px;border:1px solid #dce4ec;border-radius:9px;background:white;color:#425c7b;font-size:18px}
.hc-avatar {width:38px;height:38px;border-radius:9px;display:grid;place-items:center;background:#31577f;color:white;font-size:10px;font-weight:700}
.hc-user {display:flex;flex-direction:column;gap:4px}
.hc-user strong {font-size:10px}
.hc-user span {color:#8a9bb0;font-size:8px}
.hc-toggle {display:none}
.hc-content {max-width:1400px;margin:auto;padding:35px 33px}
.hc-heading {margin-bottom:25px}
.hc-eyebrow {color:#b17b17;font-size:9px;letter-spacing:1.4px;font-weight:800;margin-bottom:10px}
.hc-heading h1 {font-size:30px;font-weight:500;letter-spacing:-1px;margin:0 0 8px}
.hc-heading p {font-size:12px;color:#8293a9;margin:0}
.hc-hero {background:#193d64;color:white;padding:30px;border-radius:14px;margin-bottom:20px}
.hc-hero h2 {font-size:21px;margin:0 0 9px}
.hc-hero p {font-size:11px;color:#d0ddec;margin:0 0 20px}
.hc-hero-search {max-width:560px;display:flex;background:white;border-radius:9px;padding:5px}
.hc-hero-search input {flex:1;min-width:0;border:0;outline:0;padding:10px 12px;font-family:inherit;font-size:11px}
.hc-hero-search button {border:0;border-radius:7px;background:#e5b23b;color:#173452;padding:0 17px;font-weight:700;cursor:pointer}
.hc-section-title {font-size:15px;margin:27px 0 15px}
.hc-grid {display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;margin-bottom:25px}
.hc-topic {background:white;border:1px solid #dce4ec;border-radius:12px;padding:19px}
.hc-topic-icon {width:37px;height:37px;border-radius:10px;background:#edf3f8;color:#244c74;display:grid;place-items:center;font-size:19px;margin-bottom:13px}
.hc-topic h3 {font-size:12px;margin:0 0 7px}
.hc-topic p {font-size:9px;color:#8293a9;line-height:1.7;margin:0}
.hc-faq-list {display:flex;flex-direction:column;gap:10px}
.hc-faq {background:white;border:1px solid #dce4ec;border-radius:10px;overflow:hidden}
.hc-question {width:100%;padding:17px 19px;display:flex;justify-content:space-between;align-items:center;gap:15px;border:0;background:white;text-align:left;color:#193957;font-family:inherit;font-size:11px;font-weight:600;cursor:pointer}
.hc-question span:last-child {font-size:17px;color:#8194aa}
.hc-answer {display:none;padding:0 19px 17px;color:#71849b;font-size:10px;line-height:1.8}
.hc-faq.open .hc-answer {display:block}
.hc-faq.open .hc-question span:last-child {transform:rotate(45deg)}
.hc-contact {background:white;border:1px solid #dce4ec;border-radius:12px;padding:22px;margin-top:25px}
.hc-contact h2 {font-size:15px;margin:0 0 8px}
.hc-contact p {font-size:10px;color:#8293a9;line-height:1.7}
.hc-contact-details {display:flex;flex-wrap:wrap;gap:25px;margin-top:15px}
.hc-contact-details div {font-size:10px;color:#526983}
.hc-contact-details strong {display:block;color:#193957;margin-bottom:5px}
.hc-empty {display:none;padding:15px;color:#8293a9;font-size:11px}
@media(max-width:900px){.hc-grid{grid-template-columns:repeat(2,1fr)}}
@media(max-width:768px){
 .hc-sidebar{transform:translateX(-100%);transition:.25s}
 .hc-sidebar.open{transform:translateX(0)}
 .hc-main{margin-left:0}
 .hc-toggle{display:block;width:35px;height:35px;border:1px solid #dce4ec;background:white;border-radius:7px;cursor:pointer}
 .hc-topbar{padding:0 15px;gap:12px}
 .hc-top-right{gap:8px}
 .hc-search{display:none}
 .hc-content{padding:25px 18px}
}
@media(max-width:520px){
 .hc-content{padding:22px 13px}
 .hc-grid{grid-template-columns:1fr}
 .hc-heading h1{font-size:26px}
 .hc-user{display:none}
 .hc-hero{padding:22px}
 .hc-hero h2{font-size:18px}
}
</style>
<link rel="stylesheet" href="css/mobile-sidebar.css?v=<?= filemtime(__DIR__ . '/css/mobile-sidebar.css') ?>">
</head>

<body class="hc-page">
<aside class="hc-sidebar" id="hcSidebar">
    <div class="hc-brand">
        <img src="img/logo.jpg" alt="ZPPSU Logo" class="hc-logo">
        <div><h2>COMPLAINT AND FEEDBACK</h2><span>Your complaints and feedback are heard.</span></div>
    </div>

    <div class="hc-menu-label">WORKSPACE</div>
    <nav class="hc-nav">
        <a href="dashboard.php"><span class="hc-nav-icon">▦</span>Overview</a>
        <a href="my_complaints.php"><span class="hc-nav-icon">▤</span>My complaints</a>
        <a href="feedback.php"><span class="hc-nav-icon">▢</span>Feedback</a>
        <a href="reports.php"><span class="hc-nav-icon">♧</span>Reports</a>
    </nav>

    <div class="hc-menu-label hc-support-label">SUPPORT</div>
    <nav class="hc-nav">
        <a href="help_center.php" class="active"><span class="hc-nav-icon">ⓘ</span>Help center</a>
        <a href="settings.php"><span class="hc-nav-icon">⚙</span>Settings</a>
    </nav>

    <div class="hc-help-box">
        <div class="hc-help-icon">▤</div>
        <h4>Need immediate help?</h4>
        <p>Contact the Student Affairs and Services office.</p>
    </div>
</aside>

<main class="hc-main">
<header class="hc-topbar">
    <button class="hc-toggle" id="hcToggle" type="button" aria-label="Open navigation" aria-controls="hcSidebar" aria-expanded="false">☰</button>
    <div class="hc-top-title"><span>STUDENT PORTAL</span><h3>Help Center</h3></div>
    <div class="hc-top-right">
        <div class="hc-search">⌕ <input type="text" placeholder="Search complaints..."></div>
        <button class="hc-notify" type="button">♧</button>
        <div class="hc-avatar"><?php echo htmlspecialchars($initials); ?></div>
        <div class="hc-user"><strong><?php echo htmlspecialchars($username); ?></strong><span>Student</span></div>
    </div>
</header>

<section class="hc-content">
    <div class="hc-heading">
        <div class="hc-eyebrow">SUPPORT &amp; GUIDANCE</div>
        <h1>Help Center</h1>
        <p>Find answers and learn how to use the Complaint and Feedback System portal.</p>
    </div>

    <div class="hc-hero">
        <h2>How can we help you?</h2>
        <p>Search for answers about complaints, feedback, and your account.</p>
        <div class="hc-hero-search">
            <input type="search" id="hcSearch" placeholder="Search frequently asked questions...">
            <button type="button" id="hcSearchBtn">Search</button>
        </div>
    </div>

    <h2 class="hc-section-title">How can we assist you?</h2>
    <div class="hc-grid">
        <div class="hc-topic"><div class="hc-topic-icon">▤</div><h3>Submit a complaint</h3><p>Learn how to report a concern and provide the necessary details.</p></div>
        <div class="hc-topic"><div class="hc-topic-icon">⌕</div><h3>Track your complaint</h3><p>Check the status and updates of your submitted concerns.</p></div>
        <div class="hc-topic"><div class="hc-topic-icon">▢</div><h3>Send feedback</h3><p>Share your experience and suggestions about university services.</p></div>
    </div>

    <h2 class="hc-section-title">Frequently asked questions</h2>

    <div class="hc-faq-list" id="hcFaqList">
        <div class="hc-faq">
            <button class="hc-question" type="button"><span>How do I submit a complaint?</span><span>+</span></button>
            <div class="hc-answer">Go to the My Complaints or Overview page and select the option to submit a new complaint. Choose the appropriate category, enter a subject, and provide the details of your concern before submitting.</div>
        </div>

        <div class="hc-faq">
            <button class="hc-question" type="button"><span>How can I check the status of my complaint?</span><span>+</span></button>
            <div class="hc-answer">Open My Complaints to view your submitted concerns and their current status. Select a complaint to view its available details and updates.</div>
        </div>

        <div class="hc-faq">
            <button class="hc-question" type="button"><span>What do the complaint statuses mean?</span><span>+</span></button>
            <div class="hc-answer"><strong>Submitted:</strong> Your complaint has been received. <strong>In Review:</strong> It is being checked. <strong>Assigned:</strong> It has been forwarded to the appropriate office. <strong>Resolved:</strong> The concern has been addressed or marked as resolved by authorized personnel.</div>
        </div>

        <div class="hc-faq">
            <button class="hc-question" type="button"><span>Can I submit feedback without showing my name?</span><span>+</span></button>
            <div class="hc-answer">If the anonymous feedback option is available on the Feedback page, you may select it before submitting your feedback.</div>
        </div>

        <div class="hc-faq">
            <button class="hc-question" type="button"><span>Can I submit more than one complaint?</span><span>+</span></button>
            <div class="hc-answer">You may submit separate complaints for different concerns. Provide accurate information for each submission so it can be properly reviewed.</div>
        </div>

        <div class="hc-faq">
            <button class="hc-question" type="button"><span>Who handles submitted complaints?</span><span>+</span></button>
            <div class="hc-answer">Authorized personnel review and manage submitted complaints. Concerns may be forwarded to the appropriate university office for action.</div>
        </div>

        <div class="hc-empty" id="hcEmpty">No matching questions found.</div>
    </div>

    <div class="hc-contact">
        <h2>Still need assistance?</h2>
        <p>If you cannot find the answer you need, contact the university's Office of Student Affairs and Services (OSAS).</p>
        <div class="hc-contact-details">
            <div><strong>Office</strong>Office of Student Affairs and Services</div>
            <div><strong>Location</strong>ZPPSU</div>
            <div><strong>Assistance</strong>Visit the appropriate university office</div>
        </div>
    </div>
</section>
</main>

<script>
document.querySelectorAll('.hc-question').forEach(function(button) {
    button.addEventListener('click', function() {
        button.parentElement.classList.toggle('open');
    });
});

function filterFAQs() {
    const query = document.getElementById('hcSearch').value.toLowerCase().trim();
    const faqs = document.querySelectorAll('.hc-faq');
    let visible = 0;

    faqs.forEach(function(faq) {
        const match = faq.textContent.toLowerCase().includes(query);
        faq.style.display = match ? '' : 'none';
        if (match) visible++;
    });

    document.getElementById('hcEmpty').style.display = visible ? 'none' : 'block';
}

document.getElementById('hcSearchBtn').addEventListener('click', filterFAQs);
document.getElementById('hcSearch').addEventListener('input', filterFAQs);
</script>
<script src="../notifications.js"></script>
<script src="../mobile-sidebar.js?v=<?= filemtime(__DIR__ . '/../mobile-sidebar.js') ?>"></script>
</body>
</html>
