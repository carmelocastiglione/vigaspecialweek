<?php

namespace App\Enums;

enum EnrollmentOrigin: string
{
    case STUDENT = 'student';
    case STAFF = 'staff';
    case ALGORITHM = 'algorithm';
}
