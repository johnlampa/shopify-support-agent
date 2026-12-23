<?php

namespace App\Ai\Tools;

use App\Ai\TicketContext;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\File;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class ReadPolicy implements Tool
{
    private const TOPICS = ['returns', 'shipping'];

    public function __construct(private TicketContext $context) {}

    public function name(): string
    {
        return 'read_policy';
    }

    public function description(): string
    {
        return 'Read the store\'s written policy on returns and refunds, or on shipping.';
    }

    public function handle(Request $request): string
    {
        $topic = $request['topic'];

        return in_array($topic, self::TOPICS, true)
            ? $this->context->tell(File::get(resource_path("policies/{$topic}.md")))
            : 'There is no policy on that. Use hand_over if you cannot answer without it.';
    }

    public function schema(JsonSchema $schema): array
    {
        return ['topic' => $schema->string()->enum(self::TOPICS)->required()];
    }
}
