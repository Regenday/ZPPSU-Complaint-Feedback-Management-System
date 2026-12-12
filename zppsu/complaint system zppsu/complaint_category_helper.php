<?php

function getComplaintCategories(mysqli $db): array
{
    $categories = [];
    $result = mysqli_query($db, 'SELECT id, category_name FROM complaint_categories WHERE is_active = 1 ORDER BY category_name');
    if (!$result) {
        throw new RuntimeException('Unable to load complaint categories: ' . mysqli_error($db));
    }

    while ($row = mysqli_fetch_assoc($result)) {
        $categories[] = $row;
    }
    mysqli_free_result($result);

    return $categories;
}
