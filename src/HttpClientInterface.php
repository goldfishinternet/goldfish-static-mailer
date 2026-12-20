<?php

declare(strict_types=1);

namespace Goldfish\StaticMailer;

interface HttpClientInterface
{
    public function post(
        string $url,
        array $data,
        int $timeout = 10
    ): array;
}