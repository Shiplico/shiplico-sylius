<?php

declare(strict_types=1);

namespace Tests\Shiplico\SyliusPlugin\TestApplication;

use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Answers in place of Shiplico and remembers the calls.
 */
final class ShiplicoAnswers
{
    /** @var list<array{method: string, url: string, body: mixed}> */
    public array $calls = [];

    public int $status = 200;

    /**
     * @param array<string, mixed> $options
     */
    public function __invoke(string $method, string $url, array $options): MockResponse
    {
        $body = $options['body'] ?? '';
        $this->calls[] = ['method' => $method, 'url' => $url, 'body' => json_decode(\is_string($body) ? $body : '', true)];

        return new JsonMockResponse([
            'id' => '7',
            'reference' => '000000007',
            'status' => 'ready',
            'problems' => [],
            'parcels' => [],
            'placedAt' => '2026-12-25T10:00:00+00:00',
            'importedAt' => '2026-12-25T10:00:00+00:00',
        ], ['http_code' => $this->status]);
    }
}
