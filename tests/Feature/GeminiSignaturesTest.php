<?php

namespace Tests\Feature;

use App\Ai\GeminiSignatures;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Tests\TestCase;

class GeminiSignaturesTest extends TestCase
{
    public function test_a_signature_is_returned_with_its_tool_call_and_only_to_gemini(): void
    {
        $signature = ['google' => ['thought_signature' => 'abc']];
        $answer = json_encode(['choices' => [['message' => ['tool_calls' => [['id' => 'call-1', 'extra_content' => $signature]]]]]]);
        $sent = [];
        $stack = HandlerStack::create(new MockHandler(array_fill(0, 3, new Response(200, [], $answer))));
        $stack->push(new GeminiSignatures);
        $stack->push(Middleware::history($sent));
        $client = new Client(['handler' => $stack]);
        $followUp = ['json' => ['messages' => [['role' => 'assistant', 'tool_calls' => [['id' => 'call-1']]]], 'properties' => (object) []]];

        $first = $client->post('https://generativelanguage.googleapis.com/chat', ['json' => []]);
        $client->post('https://generativelanguage.googleapis.com/chat', $followUp);
        $client->post('https://other.example/chat', $followUp);

        $this->assertSame($answer, (string) $first->getBody());
        $this->assertStringContainsString('"properties":{}', (string) $sent[1]['request']->getBody());
        $this->assertSame($signature, json_decode((string) $sent[1]['request']->getBody(), true)['messages'][0]['tool_calls'][0]['extra_content']);
        $this->assertStringNotContainsString('extra_content', (string) $sent[2]['request']->getBody());
    }
}
