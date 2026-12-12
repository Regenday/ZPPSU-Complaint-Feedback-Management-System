<?php

function bindFeedbackStatement(mysqli_stmt $statement, string $types, array &$parameters): void
{
    if (!$parameters) {
        return;
    }

    $bind = [$statement, $types];
    foreach (array_keys($parameters) as $key) {
        $bind[] = &$parameters[$key];
    }
    call_user_func_array('mysqli_stmt_bind_param', $bind);
}

function loadAdminFeedbackReport(
    mysqli $db,
    string $departmentFilter = '',
    int $ratingFilter = 0,
    int $page = 1,
    int $pageSize = 10
): array {
    if ($ratingFilter < 1 || $ratingFilter > 5) {
        $ratingFilter = 0;
    }
    $page = max(1, $page);
    $pageSize = max(1, $pageSize);

    $departmentWhere = '';
    $departmentParameters = [];
    $departmentTypes = '';
    if ($departmentFilter !== '') {
        $departmentWhere = ' WHERE subject = ?';
        $departmentParameters[] = $departmentFilter;
        $departmentTypes = 's';
    }

    $summaryStatement = mysqli_prepare(
        $db,
        'SELECT COUNT(*) AS total, AVG(rating) AS average_rating FROM feedback' . $departmentWhere
    );
    if (!$summaryStatement) {
        throw new RuntimeException('Unable to prepare department feedback summary: ' . mysqli_error($db));
    }
    bindFeedbackStatement($summaryStatement, $departmentTypes, $departmentParameters);
    if (!mysqli_stmt_execute($summaryStatement)) {
        $error = mysqli_stmt_error($summaryStatement);
        mysqli_stmt_close($summaryStatement);
        throw new RuntimeException('Unable to load department feedback summary: ' . $error);
    }
    $feedbackSummary = mysqli_fetch_assoc(mysqli_stmt_get_result($summaryStatement));
    mysqli_stmt_close($summaryStatement);
    $totalFeedback = (int)($feedbackSummary['total'] ?? 0);

    $ratingCounts = array_fill(1, 5, 0);
    $ratingStatement = mysqli_prepare(
        $db,
        'SELECT rating, COUNT(*) AS total FROM feedback' . $departmentWhere . ' GROUP BY rating'
    );
    if (!$ratingStatement) {
        throw new RuntimeException('Unable to prepare feedback ratings: ' . mysqli_error($db));
    }
    $ratingParameters = $departmentParameters;
    bindFeedbackStatement($ratingStatement, $departmentTypes, $ratingParameters);
    if (!mysqli_stmt_execute($ratingStatement)) {
        $error = mysqli_stmt_error($ratingStatement);
        mysqli_stmt_close($ratingStatement);
        throw new RuntimeException('Unable to load feedback ratings: ' . $error);
    }
    $ratingResult = mysqli_stmt_get_result($ratingStatement);
    while ($row = mysqli_fetch_assoc($ratingResult)) {
        $rating = (int)$row['rating'];
        if ($rating >= 1 && $rating <= 5) {
            $ratingCounts[$rating] = (int)$row['total'];
        }
    }
    mysqli_stmt_close($ratingStatement);

    $conditions = [];
    $parameters = [];
    $types = '';
    if ($departmentFilter !== '') {
        $conditions[] = 'f.subject = ?';
        $types .= 's';
        $parameters[] = $departmentFilter;
    }
    if ($ratingFilter) {
        $conditions[] = 'f.rating = ?';
        $types .= 'i';
        $parameters[] = $ratingFilter;
    }
    $whereSql = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';

    $countStatement = mysqli_prepare($db, 'SELECT COUNT(*) FROM feedback f' . $whereSql);
    if (!$countStatement) {
        throw new RuntimeException('Unable to prepare feedback count: ' . mysqli_error($db));
    }
    $countParameters = $parameters;
    bindFeedbackStatement($countStatement, $types, $countParameters);
    if (!mysqli_stmt_execute($countStatement)) {
        $error = mysqli_stmt_error($countStatement);
        mysqli_stmt_close($countStatement);
        throw new RuntimeException('Unable to count filtered feedback: ' . $error);
    }
    $filteredFeedbackCount = (int)mysqli_fetch_row(mysqli_stmt_get_result($countStatement))[0];
    mysqli_stmt_close($countStatement);

    $totalPages = max(1, (int)ceil($filteredFeedbackCount / $pageSize));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $pageSize;
    $feedbackSql = 'SELECT f.*, u.full_name FROM feedback f LEFT JOIN users u ON u.id=f.user_id'
        . $whereSql . ' ORDER BY f.submitted_at DESC LIMIT ? OFFSET ?';
    $listTypes = $types . 'ii';
    $listParameters = $parameters;
    $listParameters[] = $pageSize;
    $listParameters[] = $offset;
    $statement = mysqli_prepare($db, $feedbackSql);
    if (!$statement) {
        throw new RuntimeException('Unable to prepare feedback list: ' . mysqli_error($db));
    }
    bindFeedbackStatement($statement, $listTypes, $listParameters);
    if (!mysqli_stmt_execute($statement)) {
        $error = mysqli_stmt_error($statement);
        mysqli_stmt_close($statement);
        throw new RuntimeException('Unable to load feedback list: ' . $error);
    }
    $feedback = [];
    $result = mysqli_stmt_get_result($statement);
    while ($row = mysqli_fetch_assoc($result)) {
        $feedback[] = $row;
    }
    mysqli_stmt_close($statement);

    return [
        'feedbackSummary' => $feedbackSummary,
        'totalFeedback' => $totalFeedback,
        'ratingCounts' => $ratingCounts,
        'filteredFeedbackCount' => $filteredFeedbackCount,
        'totalPages' => $totalPages,
        'page' => $page,
        'pageSize' => $pageSize,
        'departmentFilter' => $departmentFilter,
        'ratingFilter' => $ratingFilter,
        'feedback' => $feedback,
    ];
}

function ensureFeedbackSchema(mysqli $db): void
{
    $result = mysqli_query($db, "SHOW COLUMNS FROM feedback LIKE 'is_anonymous'");
    if (!$result) {
        throw new RuntimeException('Unable to inspect feedback privacy settings: ' . mysqli_error($db));
    }

    $columnExists = mysqli_num_rows($result) > 0;
    mysqli_free_result($result);
    if (!$columnExists && !mysqli_query(
        $db,
        'ALTER TABLE feedback ADD COLUMN is_anonymous TINYINT(1) NOT NULL DEFAULT 0 AFTER user_id'
    )) {
        throw new RuntimeException('Unable to enable anonymous feedback: ' . mysqli_error($db));
    }
}
