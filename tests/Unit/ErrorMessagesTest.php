<?php

declare(strict_types=1);

namespace OCA\CookNest\Tests\Unit;

use OCA\CookNest\Service\ErrorMessages;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

final class ErrorMessagesTest extends TestCase {
    private function messages(): ErrorMessages {
        $l10n = $this->createMock(IL10N::class);
        $l10n->method('t')->willReturnCallback(static fn (string $text, array|string $params = []): string => vsprintf($text, (array)$params));
        return new ErrorMessages($l10n);
    }

    private function httpFailure(string $message, string $url, ?int $status = null, string $body = ''): \RuntimeException {
        return new class($message, $url, $status, $body) extends \RuntimeException {
            public function __construct(string $message, private string $url, private ?int $status, private string $body) {
                parent::__construct($message);
            }

            public function getRequest(): object {
                $url = $this->url;
                return new class($url) {
                    public function __construct(private string $url) {
                    }

                    public function getUri(): string {
                        return $this->url;
                    }
                };
            }

            public function getResponse(): ?object {
                if ($this->status === null) {
                    return null;
                }
                return new class($this->status, $this->body) {
                    public function __construct(private int $status, private string $body) {
                    }

                    public function getStatusCode(): int {
                        return $this->status;
                    }

                    public function getBody(): string {
                        return $this->body;
                    }
                };
            }
        };
    }

    public function testLocalAddressBlockedExplainsTheFix(): void {
        $message = $this->messages()->message(new \RuntimeException('Host "192.168.11.134" (192.168.11.134:11434) violates local access rules'), 'Ollama');
        self::assertStringContainsString('allow_local_remote_servers', $message);
        self::assertStringContainsString('192.168.11.134', $message);
    }

    public function testConnectionRefusedNamesServiceAndAddress(): void {
        $e = $this->httpFailure('cURL error 7: Failed to connect to 192.168.11.134 port 11434 after 0 ms: Connection refused (see https://curl.haxx.se/libcurl/c/libcurl-errors.html)', 'http://192.168.11.134:11434/v1/chat/completions');
        $message = $this->messages()->message($e, 'Ollama');
        self::assertStringContainsString('Ollama at http://192.168.11.134:11434 is not reachable', $message);
    }

    public function testTimeout(): void {
        $e = $this->httpFailure('cURL error 28: Operation timed out after 90001 milliseconds', 'http://ollama:11434/v1/chat/completions');
        self::assertStringContainsString('did not answer in time', $this->messages()->message($e, 'Ollama'));
    }

    public function testUnknownModelShowsProviderDetail(): void {
        $e = $this->httpFailure('Client error: 404', 'http://ollama:11434/v1/chat/completions', 404, '{"error":{"message":"model \"gemma4:12b\" not found, try pulling it first"}}');
        $message = $this->messages()->message($e, 'Ollama');
        self::assertStringContainsString('does not know this model', $message);
        self::assertStringContainsString('gemma4:12b', $message);
    }

    public function testRejectedKey(): void {
        $e = $this->httpFailure('Client error: 401', 'https://api.openai.com/v1/chat/completions', 401, '{"error":{"message":"Incorrect API key"}}');
        self::assertStringContainsString('rejected the API key', $this->messages()->message($e, 'OpenAI'));
    }

    public function testUnknownErrorsKeepTheirMessage(): void {
        self::assertStringContainsString('boom', $this->messages()->message(new \LogicException('boom')));
    }
}
