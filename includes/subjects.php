<?php
declare(strict_types=1);

function subject_parent_group(string $subjectName): string
{
    $compactName = preg_replace('/[^a-z0-9]/u', '', mb_strtolower($subjectName, 'UTF-8'));
    if (!is_string($compactName)) {
        return '';
    }

    $__whileItems_0 = (
[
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
    ]
    );
    $__whileKeys_0 = array_keys($__whileItems_0);
    $__whileIndex_0 = 0;
    while ($__whileIndex_0 < count($__whileKeys_0)) {
        $__whileKey_0 = $__whileKeys_0[$__whileIndex_0];
        $religiousSubject = $__whileItems_0[$__whileKey_0];
        ++$__whileIndex_0;
        if ($compactName === $religiousSubject) {
            return 'Agama';
        }
    }

    return '';
}
