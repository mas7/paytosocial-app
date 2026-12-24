<?php

namespace App\Modules\Assistant\Actions;

use App\Modules\Assistant\Contracts\AiAssistant;
use App\Modules\Assistant\Contracts\AssistantTool;
use App\Modules\Assistant\Data\AssistantContext;
use App\Modules\Assistant\Data\FunctionCall;
use App\Modules\Assistant\Exceptions\AssistantUnavailable;
use App\Modules\Assistant\Models\AssistantConversation;
use App\Modules\Assistant\Models\AssistantMessage;
use App\Modules\Assistant\Models\AssistantPostProposal;
use App\Modules\Assistant\Support\AssistantUsage;
use App\Modules\Assistant\Support\SystemInstruction;
use App\Modules\Assistant\Tools\GetHelp;
use App\Modules\Assistant\Tools\ListPosts;
use App\Modules\Assistant\Tools\ProposePost;
use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Throwable;

/**
 * Answers one user message in the request's workspace.
 *
 * It counts the message against the daily limits, stores it, sends the last
 * 20 messages to the model, and runs the tools the model asks for (up to
 * four rounds) as the signed-in user. Only the user message and the final
 * answer are stored. Returns the conversation, the answer, and any post
 * proposals drafted on the way.
 */
class SendAssistantMessage
{
    private const MAX_ROUNDS = 4;

    private const HISTORY_MESSAGES = 20;

    private const GAVE_UP = "I couldn't finish that request. Try asking in a different way.";

    public function __construct(
        private AiAssistant $assistant,
        private AssistantUsage $usage,
        private SystemInstruction $systemInstruction,
        private ListPosts $listPosts,
        private ProposePost $proposePost,
        private GetHelp $getHelp,
    ) {}

    /** @return array{conversation: AssistantConversation, message: AssistantMessage, proposals: Collection<int, AssistantPostProposal>} */
    public function execute(User $actor, Workspace $workspace, string $message, ?string $conversationId): array
    {
        if (blank(config('services.gemini.api_key'))) {
            throw new AssistantUnavailable;
        }

        $this->usage->consume($actor, $workspace);

        $conversation = $this->conversation($actor, $workspace, $conversationId, $message);
        $conversation->messages()->create(['role' => 'user', 'content' => $message]);

        $context = new AssistantContext($actor, $workspace, $conversation);
        $answer = $conversation->messages()->create(['role' => 'assistant', 'content' => $this->answer($context)]);
        $conversation->update(['last_message_at' => now()]);

        return [
            'conversation' => $conversation,
            'message' => $answer,
            'proposals' => AssistantPostProposal::query()->whereIn('id', $context->proposalIds)->get(),
        ];
    }

    private function answer(AssistantContext $context): string
    {
        $tools = [$this->listPosts, $this->proposePost, $this->getHelp];
        $instruction = $this->systemInstruction->build($context->actor, $context->workspace);
        $steps = $this->history($context->conversation);

        for ($round = 0; $round < self::MAX_ROUNDS; $round++) {
            $reply = $this->assistant->respond($instruction, $steps, $tools);

            if ($reply->functionCalls === []) {
                return filled($reply->text) ? (string) $reply->text : self::GAVE_UP;
            }

            foreach ($reply->functionCalls as $call) {
                $result = $this->runTool($tools, $call, $context);
                $steps[] = ['role' => 'function_call', 'id' => $call->id, 'name' => $call->name, 'arguments' => $call->arguments, 'signature' => $call->signature];
                $steps[] = ['role' => 'function_result', 'call_id' => $call->id, 'name' => $call->name, 'result' => $result, 'is_error' => isset($result['error'])];
            }
        }

        return self::GAVE_UP;
    }

    /**
     * @param  list<AssistantTool>  $tools
     * @return array<string, mixed>
     */
    private function runTool(array $tools, FunctionCall $call, AssistantContext $context): array
    {
        $tool = collect($tools)->first(fn (AssistantTool $tool): bool => $tool->name() === $call->name);

        if ($tool === null) {
            return ['error' => "There is no tool named {$call->name}."];
        }

        try {
            return $tool->run($context, $call->arguments);
        } catch (Throwable $exception) {
            report($exception);

            return ['error' => 'The tool failed. Tell the user to try again.'];
        }
    }

    /** @return list<array{role: string, text: string}> */
    private function history(AssistantConversation $conversation): array
    {
        return AssistantMessage::query()
            ->where('conversation_id', $conversation->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(self::HISTORY_MESSAGES)
            ->get()
            ->reverse()
            ->map(fn (AssistantMessage $message): array => ['role' => $message->role === 'user' ? 'user' : 'model', 'text' => $message->content])
            ->values()
            ->all();
    }

    private function conversation(User $actor, Workspace $workspace, ?string $conversationId, string $message): AssistantConversation
    {
        if ($conversationId !== null) {
            return AssistantConversation::query()
                ->where('workspace_id', $workspace->id)
                ->where('user_id', $actor->id)
                ->whereKey($conversationId)
                ->firstOrFail();
        }

        return AssistantConversation::query()->create([
            'workspace_id' => $workspace->id,
            'user_id' => $actor->id,
            'title' => Str::limit($message, 60),
        ]);
    }
}
