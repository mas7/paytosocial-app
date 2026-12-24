<?php

namespace App\Modules\Publishing\Actions;

use App\Exceptions\ApiExceptionRenderer;
use App\Exceptions\DomainException;
use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Models\Workspace;
use Throwable;

class ExecutePostBatch
{
    public function __construct(
        private readonly CreatePost $create,
        private readonly UpdatePost $update,
        private readonly DeletePost $delete,
        private readonly ApiExceptionRenderer $errors,
    ) {}

    /** @param list<array{method: string, path: string, body: array<string, mixed>, id: string|null}> $operations @return list<array<string, mixed>> */
    public function execute(User $actor, Workspace $workspace, array $operations): array
    {
        return array_map(
            fn (array $operation): array => $this->executeOne($actor, $workspace, $operation),
            $operations,
        );
    }

    /** @param array{method: string, path: string, body: array<string, mixed>, id: string|null} $operation @return array<string, mixed> */
    private function executeOne(User $actor, Workspace $workspace, array $operation): array
    {
        try {
            $postId = $this->postId($operation['path']);

            if ($operation['method'] === 'POST') {
                if ($postId !== null) {
                    throw new DomainException('POST operations cannot include a post ID.', 'validation_error', 'VALIDATION_FAILED', 422);
                }

                return [
                    'id' => $operation['id'],
                    'status' => 201,
                    'success' => true,
                    'post' => $this->create->execute($actor, $workspace, $this->normaliseDate($operation['body'])),
                ];
            }

            if ($postId === null) {
                throw new DomainException('This operation requires a post ID.', 'validation_error', 'VALIDATION_FAILED', 422);
            }

            if (in_array($operation['method'], ['PUT', 'PATCH'], true)) {
                return [
                    'id' => $operation['id'],
                    'status' => 200,
                    'success' => true,
                    'post' => $this->update->execute($workspace, $postId, $this->normaliseDate($operation['body'])),
                ];
            }

            $this->delete->execute($workspace, $postId);

            return [
                'id' => $operation['id'],
                'status' => 200,
                'success' => true,
                'data' => ['message' => 'Post deleted successfully', 'post_id' => $postId],
            ];
        } catch (Throwable $exception) {
            return $this->failure($operation['id'], $exception);
        }
    }

    /**
     * Each failed operation reads exactly like the same error from a single request.
     *
     * @return array<string, mixed>
     */
    private function failure(?string $id, Throwable $exception): array
    {
        [$type, $message, $code, $status] = $this->errors->describe($exception);

        if ($status >= 500) {
            report($exception);
        }

        return [
            'id' => $id,
            'status' => $status,
            'success' => false,
            'error' => ['type' => $type, 'message' => $message, 'code' => $code],
        ];
    }

    private function postId(string $path): ?string
    {
        if (preg_match('#^/(?:api/)?v1/posts(?:/([0-9a-fA-F-]+))?$#', $path, $matches) !== 1) {
            throw new DomainException('Unsupported batch operation path.', 'validation_error', 'VALIDATION_FAILED', 422);
        }

        return $matches[1] ?? null;
    }

    /** @param array<string, mixed> $body @return array<string, mixed> */
    private function normaliseDate(array $body): array
    {
        if (is_string($body['scheduled_for'] ?? null)) {
            $body['scheduled_for'] = new \DateTimeImmutable($body['scheduled_for']);
        }

        return $body;
    }
}
