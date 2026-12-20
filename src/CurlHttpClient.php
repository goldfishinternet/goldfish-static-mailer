<?php

declare(strict_types=1);

namespace Goldfish\StaticMailer;

use RuntimeException;

final class CurlHttpClient implements HttpClientInterface
{
    public function post(
        string $url,
        array $data,
        int $timeout = 10
    ): array {
        $curl = curl_init($url);

        if ($curl === false) {
            throw new RuntimeException(
                'Unable to initialise HTTP client.'
            );
        }

        try {

            curl_setopt_array($curl, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => http_build_query($data),
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => min(5, $timeout),
                CURLOPT_TIMEOUT        => $timeout,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_HTTPHEADER     => [
                    'Accept: application/json',
                    'Content-Type: application/x-www-form-urlencoded',
                ],
            ]);

            $response = curl_exec($curl);

            if ($response === false) {
                throw new RuntimeException(
                    'HTTP request failed.'
                );
            }

            $status = curl_getinfo(
                $curl,
                CURLINFO_HTTP_CODE
            );

            if ($status !== 200) {
                throw new RuntimeException(
                    'Unexpected HTTP response status.'
                );
            }

            $result = json_decode(
                $response,
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            if (!is_array($result)) {
                throw new RuntimeException(
                    'Invalid HTTP response.'
                );
            }

            return $result;

        } finally {

            curl_close($curl);
        }
    }
}