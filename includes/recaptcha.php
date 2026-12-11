<?php
declare(strict_types=1);

function verify_google_recaptcha(string $responseToken, string $secretKey, string $remoteIp): bool
{
    if (trim($responseToken) === '' || trim($secretKey) === '') {
        return false;
    }

    if (!function_exists('curl_init')) {
        error_log('RDM Lite reCAPTCHA verification failed: PHP cURL extension is unavailable.');
        return false;
    }

    $handle = curl_init('https://www.google.com/recaptcha/api/siteverify');
    if ($handle === false) {
        error_log('RDM Lite reCAPTCHA verification failed: unable to initialize cURL.');
        return false;
    }

    $configured = curl_setopt_array($handle, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query([
            'secret' => $secretKey,
            'response' => $responseToken,
            'remoteip' => $remoteIp,
        ]),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);

    if (!$configured) {
        error_log('RDM Lite reCAPTCHA verification failed: unable to configure cURL.');
        curl_close($handle);
        return false;
    }

    $body = curl_exec($handle);
    $httpStatus = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
    $curlError = curl_error($handle);
    curl_close($handle);

    if ($body === false) {
        error_log('RDM Lite reCAPTCHA request failed: ' . $curlError);
        return false;
    }

    if ($httpStatus !== 200) {
        error_log('RDM Lite reCAPTCHA request returned HTTP status ' . $httpStatus . '.');
        return false;
    }

    try {
        $result = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $exception) {
        error_log('RDM Lite reCAPTCHA returned invalid JSON: ' . $exception->getMessage());
        return false;
    }

    return is_array($result) && ($result['success'] ?? false) === true;
}
