<?php

namespace App\Ai\Tools;

use App\Ai\TicketContext;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class HandOver implements Tool
{
    public function __construct(private TicketContext $context) {}

    public function name(): string
    {
        return 'hand_over';
    }

    public function description(): string
    {
        return 'Pass the ticket to a person. Use it for anything the other tools cannot settle.';
    }

    public function handle(Request $request): string
    {
        $this->context->handover = Str::limit((string) $request['reason'], 300);

        return 'A person will take over. Write a short reply saying a colleague will look into it. Do not promise an outcome or a time.';
    }

    public function schema(JsonSchema $schema): array
    {
        return ['reason' => $schema->string()->description('One sentence for the colleague taking over')->required()];
    }
}
