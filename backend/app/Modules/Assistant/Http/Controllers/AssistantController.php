<?php

namespace App\Modules\Assistant\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Modules\Assistant\Actions\ClearConversation;
use App\Modules\Assistant\Actions\ConfirmPostProposal;
use App\Modules\Assistant\Actions\DiscardPostProposal;
use App\Modules\Assistant\Actions\RewritePostText;
use App\Modules\Assistant\Actions\SendAssistantMessage;
use App\Modules\Assistant\Http\Requests\AssistantRequest;
use App\Modules\Assistant\Http\Requests\ConfirmPostProposalRequest;
use App\Modules\Assistant\Http\Requests\RewritePostTextRequest;
use App\Modules\Assistant\Http\Requests\SendAssistantMessageRequest;
use App\Modules\Assistant\Http\Resources\AssistantMessageResource;
use App\Modules\Assistant\Http\Resources\PostProposalResource;
use App\Modules\Assistant\Models\AssistantConversation;
use App\Modules\Assistant\Queries\ConversationHistory;
use App\Modules\Publishing\Http\Resources\PostResource;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Http\JsonResponse;

class AssistantController extends Controller
{
    public function send(SendAssistantMessageRequest $request, Workspace $workspace, SendAssistantMessage $send): JsonResponse
    {
        $result = $send->execute($request->actor(), $workspace, $request->string('message')->toString(), $request->input('conversation_id'));

        return ApiResponse::json($request, ['success' => true, 'data' => [
            'conversation_id' => $result['conversation']->id,
            'message' => (new AssistantMessageResource($result['message']))->resolve($request),
            'proposals' => PostProposalResource::collection($result['proposals'])->resolve($request),
        ]]);
    }

    public function rewrite(RewritePostTextRequest $request, Workspace $workspace, RewritePostText $rewrite): JsonResponse
    {
        $text = $rewrite->execute(
            $request->actor(),
            $workspace,
            $request->string('instruction')->toString(),
            $request->string('text')->toString(),
            $request->platforms(),
            $request->maxLength(),
        );

        return ApiResponse::json($request, ['success' => true, 'data' => ['text' => $text]]);
    }

    public function conversations(AssistantRequest $request, Workspace $workspace, ConversationHistory $history): JsonResponse
    {
        return ApiResponse::json($request, ['success' => true, 'data' => [
            'conversations' => $history->list($request->actor(), $workspace)->map(fn (AssistantConversation $conversation): array => [
                'id' => $conversation->id,
                'title' => $conversation->title,
                'message_count' => $conversation->messages_count,
                'last_message_at' => $conversation->last_message_at?->toIso8601String(),
            ])->all(),
        ]]);
    }

    public function conversation(AssistantRequest $request, Workspace $workspace, string $conversation, ConversationHistory $history): JsonResponse
    {
        $found = $history->find($request->actor(), $workspace, $conversation);

        return ApiResponse::json($request, ['success' => true, 'data' => [
            'id' => $found->id,
            'title' => $found->title,
            'messages' => AssistantMessageResource::collection($found->messages)->resolve($request),
            'proposals' => PostProposalResource::collection($found->proposals)->resolve($request),
        ]]);
    }

    public function clear(AssistantRequest $request, Workspace $workspace, string $conversation, ClearConversation $clear): JsonResponse
    {
        $clear->execute($request->actor(), $workspace, $conversation);

        return ApiResponse::json($request, ['success' => true, 'message' => 'Conversation cleared']);
    }

    public function confirm(ConfirmPostProposalRequest $request, Workspace $workspace, string $proposal, ConfirmPostProposal $confirm): JsonResponse
    {
        $post = $confirm->execute($request->actor(), $workspace, $proposal);

        return ApiResponse::json($request, ['success' => true, 'data' => (new PostResource($post))->resolve($request)], 201);
    }

    public function discard(AssistantRequest $request, Workspace $workspace, string $proposal, DiscardPostProposal $discard): JsonResponse
    {
        $discarded = $discard->execute($request->actor(), $workspace, $proposal);

        return ApiResponse::json($request, ['success' => true, 'data' => (new PostProposalResource($discarded))->resolve($request)]);
    }
}
