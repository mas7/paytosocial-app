<?php

namespace App\Modules\Publishing\Http\Requests;

use App\Modules\DeveloperPlatform\Models\WorkspaceApiKey;
use App\Modules\Identity\Models\User;
use App\Modules\Publishing\Data\PostPayloadRules;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class BatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        $key = $this->attributes->get('api_key');
        $workspace = $this->attributes->get('workspace');

        return $this->attributes->get('principal_type') === 'api_key'
            && $key instanceof WorkspaceApiKey
            && $key->creator instanceof User
            && $workspace instanceof Workspace
            && $workspace->id === $key->workspace_id
            && ! ($this->user() instanceof User);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'operations' => ['required', 'array', 'min:1', 'max:100'],
            'operations.*.method' => ['required', 'in:POST,PUT,PATCH,DELETE'],
            'operations.*.path' => ['required', 'string'],
            'operations.*.body' => ['sometimes', 'array'],
            'operations.*.id' => ['sometimes', 'string'],
        ];
    }

    /** @return list<array{method: string, path: string, body: array<string, mixed>, id: string|null}> */
    public function operations(): array
    {
        $operations = $this->validated()['operations'] ?? [];
        if (! is_array($operations)) {
            return [];
        }

        $validated = [];
        foreach (array_values($operations) as $index => $operation) {
            if (! is_array($operation)) {
                continue;
            }
            $method = $operation['method'] ?? null;
            $body = is_array($operation['body'] ?? null) ? $operation['body'] : [];
            $rules = in_array($method, ['PUT', 'PATCH'], true)
                ? PostPayloadRules::update()
                : ($method === 'POST' ? PostPayloadRules::create() : []);

            if ($rules !== []) {
                try {
                    $body = Validator::make($body, $rules)->validate();
                } catch (ValidationException $exception) {
                    $messages = [];
                    foreach ($exception->errors() as $field => $errors) {
                        $messages["operations.{$index}.body.{$field}"] = $errors;
                    }
                    throw ValidationException::withMessages($messages);
                }
            }

            $validated[] = [
                'method' => (string) $method,
                'path' => (string) ($operation['path'] ?? ''),
                'body' => $body,
                'id' => isset($operation['id']) ? (string) $operation['id'] : null,
            ];
        }

        return $validated;
    }
}
