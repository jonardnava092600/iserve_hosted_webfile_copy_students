<?php

namespace App\Support;

class Courses
{
    public const GROUPS = [
        'College of Information and Technology Education' => [
            'BSIT' => 'Bachelor of Science in Information Technology',
            'BLIS' => 'Bachelor of Library and Information Science',
        ],
        'College of Engineering and Architecture' => [
            'BSCE' => 'Bachelor of Science in Civil Engineering',
            'BSEE' => 'Bachelor of Science in Electrical Engineering',
            'BSECE' => 'Bachelor of Science in Electronics Engineering',
            'BSCPE' => 'Bachelor of Science in Computer Engineering',
            'BSARCH' => 'Bachelor of Science in Architecture',
        ],
        'College of Business Management and Accountancy' => [
            'BSA' => 'Bachelor of Science in Accountancy',
            'BSBA FINMGMT' => 'Financial Management',
            'BSBA MKTGMGT' => 'Marketing Management',
            'BSBAHRM' => 'Human Resource Management',
            'BSMA' => 'Bachelor of Science in Management Accounting',
            'BSOA' => 'Bachelor of Science in Office Administration',
        ],
        'College of Teacher Education' => [
            'BEED' => 'Bachelor of Elementary Education',
            'BSEENG' => 'Secondary Education, English',
            'BSEFIL' => 'Secondary Education, Filipino',
            'BSEMATH' => 'Secondary Education, Mathematics',
            'BSEGENSCI' => 'Secondary Education, General Science',
            'BSESOCSCI' => 'Secondary Education, Social Studies',
            'BECED' => 'Bachelor of Early Childhood Education',
            'BCAED' => 'Bachelor of Culture and Arts Education',
            'BPEd' => 'Bachelor of Physical Education',
            'BSNED' => 'Bachelor of Special Needs Education',
        ],
        'College of Health Sciences' => [
            'BSN' => 'Bachelor of Science in Nursing',
            'BSMID' => 'Bachelor of Science in Midwifery',
        ],
        'College of Human Sciences' => [
            'BSPSYCH' => 'Bachelor of Science in Psychology',
            'BSSW' => 'Bachelor of Science in Social Work',
        ],
        'College of Hospitality and Tourism Management' => [
            'BSHM' => 'Bachelor of Science in Hospitality Management',
            'BST' => 'Bachelor of Science in Tourism Management',
        ],
        'College of Criminal Justice Education' => [
            'BSCRIM' => 'Bachelor of Science in Criminology',
        ],
        'College of Arts and Sciences' => [
            'BACOMM' => 'Bachelor of Arts in Communication',
        ],
        'College of Pharmacy' => [
            'BSPHARMACY' => 'Bachelor of Science in Pharmacy',
        ],
    ];

    public const OTHER = '__other__';

    public static function all(): array
    {
        $flat = [];
        foreach (self::GROUPS as $group => $courses) {
            foreach ($courses as $code => $title) {
                $flat[$code] = $title;
            }
        }
        return $flat;
    }

    public static function codes(): array
    {
        return array_keys(self::all());
    }

    public static function title(string $code): string
    {
        return self::all()[$code] ?? $code;
    }

    public static function isValid(string $code): bool
    {
        return $code === self::OTHER || array_key_exists($code, self::all());
    }
}
