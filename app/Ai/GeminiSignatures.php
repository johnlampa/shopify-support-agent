<?php

namespace App\Ai;

use GuzzleHttp\Psr7\Utils;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * Gemini signs each tool call and rejects the next request if the signature is missing. The AI SDK drops it
 * on OpenAI-compatible endpoints, so this puts it back. It can go once the SDK does this itself.
 */
class GeminiSignatures
{
    private const HOST = 'generativelanguage.googleapis.com';

    /** @var array<string, mixed> */
    private array $signatures = [];

    public function __invoke(callable $next): callable
    {
        return fn (RequestInterface $request, array $options) => $request->getUri()->getHost() === self::HOST
            ? $next($this->restore($request), $options)->then(fn (ResponseInterface $response) => $this->remember($response))
            : $next($request, $options);
    }

    private function remember(ResponseInterface $response): ResponseInterface
    {
        $body = (string) $response->getBody();

        foreach (json_decode($body, true)['choices'][0]['message']['tool_calls'] ?? [] as $call) {
            if (isset($call['id'], $call['extra_content'])) {
                $this->signatures[$call['id']] = $call['extra_content'];
            }
        }

        // A queue worker lives for hours, so keep only recent calls.
        $this->signatures = array_slice($this->signatures, -50, null, true);

        return $response->withBody(Utils::streamFor($body));
    }

    private function restore(RequestInterface $request): RequestInterface
    {
        $body = (string) $request->getBody();
        $payload = json_decode($body);

        foreach ($payload->messages ?? [] as $message) {
            foreach ($message->tool_calls ?? [] as $call) {
                if (isset($this->signatures[$call->id])) {
                    $call->extra_content = $this->signatures[$call->id];
                }
            }
        }

        return $request->withBody(Utils::streamFor($payload === null ? $body : json_encode($payload)))->withoutHeader('Content-Length');
    }
}
