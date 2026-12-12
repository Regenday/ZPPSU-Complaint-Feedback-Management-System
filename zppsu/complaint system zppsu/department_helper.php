<?php

function getDepartmentOptions(mysqli $db): array
{
    $result = mysqli_query($db, 'SELECT id, department_name FROM departments WHERE is_active = 1 ORDER BY department_name');
    if (!$result) {
        throw new RuntimeException('Unable to load departments: ' . mysqli_error($db));
    }

    $departments = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $row['id'] = (int)$row['id'];
        $departments[] = $row;
    }
    mysqli_free_result($result);

    return $departments;
}
