<?php
declare(strict_types=1);

function subject_parent_group(string $subjectName): string
{
    $compactName = preg_replace('/[^a-z0-9]/u', '', mb_strtolower($subjectName, 'UTF-8'));
    if (!is_string($compactName)) {
        return '';
    }

    foreach ([
        'ski',
        'skisejarahkebudayaanislam',
        'sejarahkebudayaanislam',
        'akidah',
        'aqidah',
        'akidahakhlak',
        'aqidahakhlak',
        'alquranhadist',
        'alquranhadis',
        'alquranhadits',
        'alquranhadith',
        'quranhadist',
        'quranhadis',
        'quranhadits',
        'quranhadith',
        'fiqih',
        'fikih',
    ] as $religiousSubject) {
        if ($compactName === $religiousSubject) {
            return 'Agama';
        }
    }

    return '';
}
