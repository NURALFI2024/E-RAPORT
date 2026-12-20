<?php
declare(strict_types=1);

function save_teacher_photo(array $file): ?string
{
    $rawError = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if (!is_int($rawError) && !is_string($rawError)) {
        throw new RuntimeException('Foto guru gagal diunggah. Pilih file gambar kembali.');
    }
    $error = (int) $rawError;
    if ($error === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($error !== UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null)
        || !is_uploaded_file($file['tmp_name'])) {
        throw new RuntimeException('Foto guru gagal diunggah. Pilih file gambar kembali.');
    }
    $rawSize = $file['size'] ?? 0;
    if (!is_int($rawSize) && !is_string($rawSize)) {
        throw new RuntimeException('Ukuran foto maksimal 2 MB.');
    }
    if ((int) $rawSize < 1 || (int) $rawSize > 2 * 1024 * 1024) {
        throw new RuntimeException('Ukuran foto maksimal 2 MB.');
    }
    if (!class_exists('finfo')) {
        throw new RuntimeException('Ekstensi PHP Fileinfo diperlukan untuk memeriksa foto.');
    }

    $fileInfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $fileInfo->file($file['tmp_name']);
    $extensions = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    if (!is_string($mime) || !isset($extensions[$mime])) {
        throw new RuntimeException('Foto harus berformat JPG, PNG, atau WebP.');
    }
    $imageInfo = getimagesize($file['tmp_name']);
    $imageMime = is_array($imageInfo) ? ($imageInfo['mime'] ?? '') : '';
    if (!is_array($imageInfo) || $imageMime !== $mime
        || (int) $imageInfo[0] < 1 || (int) $imageInfo[1] < 1
        || (int) $imageInfo[0] * (int) $imageInfo[1] > 20000000) {
        throw new RuntimeException('File foto tidak valid atau dimensinya terlalu besar.');
    }

    $directory = dirname(__DIR__) . '/assets/teacher-photos';
    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
        throw new RuntimeException('Folder penyimpanan foto guru tidak dapat dibuat.');
    }
    $filename = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
    if (!move_uploaded_file($file['tmp_name'], $directory . DIRECTORY_SEPARATOR . $filename)) {
        throw new RuntimeException('Foto guru tidak dapat disimpan di server.');
    }

    return 'teacher-photos/' . $filename;
}

function delete_teacher_photo(?string $photoPath): void
{
    if ($photoPath === null || strpos($photoPath, 'teacher-photos/') !== 0) {
        return;
    }

    $directory = realpath(dirname(__DIR__) . '/assets/teacher-photos');
    $file = realpath(dirname(__DIR__) . '/assets/' . $photoPath);
    if ($directory === false || $file === false
        || strpos($file, $directory . DIRECTORY_SEPARATOR) !== 0) {
        return;
    }
    if (is_file($file) && !unlink($file)) {
        error_log('RDM Lite could not remove replaced teacher photo.');
    }
}

function teacher_photo_url(?string $photoPath, string $gender = 'L'): string
{
    if ($photoPath !== null && preg_match('~^teacher-photos/[a-f0-9]{32}\.(jpg|png|webp)$~D', $photoPath)) {
        return '../assets/' . $photoPath;
    }

    $defaultPhoto = strtoupper(trim($gender)) === 'P' ? 'GURU PR.jpeg' : 'GURU LK.jpeg';

    return '../assets/teacher-photos/' . rawurlencode($defaultPhoto);
}

function teacher_birth_label(string $place, ?string $date): string
{
    $place = trim($place);
    if ($date === null || $date === '') {
        return $place !== '' ? $place : '-';
    }
    $timestamp = strtotime($date);
    if ($timestamp === false) {
        return $place !== '' ? $place : '-';
    }
    $months = [
        1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
    ];
    $dateLabel = date('j', $timestamp) . ' ' . $months[(int) date('n', $timestamp)] . ' ' . date('Y', $timestamp);

    return $place !== '' ? $place . ', ' . $dateLabel : $dateLabel;
}

function teacher_birth_date_is_valid(string $date): bool
{
    if ($date === '') {
        return true;
    }
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);

    return $parsed instanceof DateTimeImmutable && $parsed->format('Y-m-d') === $date;
}
