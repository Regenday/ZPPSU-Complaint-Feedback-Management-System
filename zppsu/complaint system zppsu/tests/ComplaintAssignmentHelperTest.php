<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../complaint_assignment_helper.php';

class ComplaintAssignmentHelperTest extends TestCase
{
    public function testInvalidForwardingModeIsRejectedBeforeDatabaseAccess(): void
    {
        $db = mysqli_init();
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid complaint forwarding mode.');

        setComplaintForwardingMode($db, 'invalid');
    }
}
