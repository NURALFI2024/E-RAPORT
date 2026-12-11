<?php
declare(strict_types=1);

function verify_google_recaptcha(string $responseToken, string $secretKey, string $remoteAddress): bool
{
    if ($responseToken === '') {
        return false;
    }
    if (!function_exists('curl_init')) {
        error_log('RDM Lite reCAPTCHA verification unavailable: PHP cURL extension is missing.');
        return false;
    }

    $curl = curl_init('https://www.google.com/recaptcha/api/siteverify');
    if ($curl === false) {
        error_log('RDM Lite reCAPTCHA verification unavailable: cURL initialization failed.');
        return false;
    }

    $optionsSet = curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query([
            'secret' => $secretKey,
            'response' => $responseToken,
            'remoteip' => $remoteAddress,
        ]),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT => 8,
    ]);
    if (!$optionsSet) {
        $curlError = curl_error($curl);
        unset($curl);
        error_log('RDM Lite reCAPTCHA request could not be configured: ' . ($curlError ?: 'unknown cURL error'));
        return false;
    }
    $response = curl_exec($curl);
    $httpStatus = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $curlError = curl_error($curl);
    unset($curl);

    if (!is_string($response) || $httpStatus !== 200) {
        error_log('RDM Lite reCAPTCHA verification request failed: ' . ($curlError ?: 'HTTP ' . $httpStatus));
        return false;
    }

    try {
        $result = json_decode($response, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $exception) {
        error_log('RDM Lite reCAPTCHA response could not be decoded: ' . $exception->getMessage());
        return false;
    }

    return is_array($result) && ($result['success'] ?? false) === true;
}
