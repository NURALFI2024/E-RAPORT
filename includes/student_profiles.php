<?php
declare(strict_types=1);

function save_student_photo(array $file): ?string
{
    $rawError = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if (!is_int($rawError) && !is_string($rawError)) {
        throw new RuntimeException('Foto siswa gagal diunggah. Pilih file gambar kembali.');
    }
    $error = (int) $rawError;
    if ($error === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($error !== UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null)
        || !is_uploaded_file($file['tmp_name'])) {
        throw new RuntimeException('Foto siswa gagal diunggah. Pilih file gambar kembali.');
    }
    $rawSize = $file['size'] ?? 0;
    if ((!is_int($rawSize) && !is_string($rawSize))
        || (int) $rawSize < 1 || (int) $rawSize > 2 * 1024 * 1024) {
        throw new RuntimeException('Ukuran foto maksimal 2 MB.');
    }
    if (!class_exists('finfo')) {
        throw new RuntimeException('Ekstensi PHP Fileinfo diperlukan untuk memeriksa foto.');
    }

    $fileInfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $fileInfo->file($file['tmp_name']);
    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!is_string($mime) || !isset($extensions[$mime])) {
        throw new RuntimeException('Foto harus berformat JPG, PNG, atau WebP.');
    }
    $imageInfo = getimagesize($file['tmp_name']);
    if (!is_array($imageInfo) || ($imageInfo['mime'] ?? '') !== $mime
        || (int) $imageInfo[0] < 1 || (int) $imageInfo[1] < 1
        || (int) $imageInfo[0] * (int) $imageInfo[1] > 20000000) {
        throw new RuntimeException('File foto tidak valid atau dimensinya terlalu besar.');
    }

    $directory = dirname(__DIR__) . '/assets/student-photos';
    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
        throw new RuntimeException('Folder penyimpanan foto siswa tidak dapat dibuat.');
    }
    $filename = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
    if (!move_uploaded_file($file['tmp_name'], $directory . DIRECTORY_SEPARATOR . $filename)) {
        throw new RuntimeException('Foto siswa tidak dapat disimpan di server.');
    }

    return 'student-photos/' . $filename;
}

function delete_student_photo(?string $photoPath): void
{
    if ($photoPath === null || strpos($photoPath, 'student-photos/') !== 0) {
        return;
    }

    $directory = realpath(dirname(__DIR__) . '/assets/student-photos');
    $file = realpath(dirname(__DIR__) . '/assets/' . $photoPath);
    if ($directory === false || $file === false
        || strpos($file, $directory . DIRECTORY_SEPARATOR) !== 0) {
        return;
    }
    if (is_file($file) && !unlink($file)) {
        error_log('RDM Lite could not remove replaced student photo.');
    }
}

function student_photo_url(?string $photoPath, string $gender = 'L'): string
{
    if ($photoPath !== null && preg_match('~^student-photos/[a-f0-9]{32}\.(jpg|png|webp)$~D', $photoPath)) {
        return '../assets/' . $photoPath;
    }

    $defaultPhoto = strtoupper(trim($gender)) === 'P' ? 'SISWA PR.jpeg' : 'SISWA LK.jpeg';

    return '../assets/student-photos/' . rawurlencode($defaultPhoto);
}
