<?php

use App\Modules\Assistant\Data\FunctionCall;
use App\Modules\Assistant\Exceptions\AssistantUnavailable;
use App\Modules\Assistant\Integrations\Gemini\GeminiAssistant;
use App\Modules\Assistant\Tools\GetHelp;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    config(['services.gemini' => ['api_key' => 'gemini-key', 'model' => 'gemini-3.8-flash', 'base_url' => 'https://generativelanguage.googleapis.com/v1beta']]);
    Http::swap(new Factory);
    Http::preventStrayRequests();
});

it('sends a stateless Interactions request with tools and full history', function () {
    Http::fake(['generativelanguage.googleapis.com/v1beta/interactions' => Http::response([
        'id' => 'int_1', 'status' => 'completed',
        'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => 'Hello '], ['type' => 'text', 'text' => 'there.']]]],
    ])]);

    $reply = app(GeminiAssistant::class)->respond('Be helpful.', [
        ['role' => 'user', 'text' => 'Hi'],
        ['role' => 'function_call', 'id' => 'fc_1', 'name' => 'get_help', 'arguments' => ['topic' => 'pricing'], 'signature' => 'sig'],
        ['role' => 'function_result', 'call_id' => 'fc_1', 'name' => 'get_help', 'result' => ['text' => '$49'], 'is_error' => false],
        ['role' => 'model', 'text' => 'It costs $49.'],
    ], [app(GetHelp::class)]);

    expect($reply->text)->toBe('Hello there.')->and($reply->functionCalls)->toBe([]);
    Http::assertSent(function (Request $request): bool {
        $body = $request->data();

        return $request->hasHeader('x-goog-api-key', 'gemini-key')
            && $body['model'] === 'gemini-3.8-flash'
            && $body['store'] === false
            && $body['system_instruction'] === 'Be helpful.'
            && $body['tools'][0]['type'] === 'function'
            && $body['tools'][0]['name'] === 'get_help'
            && $body['tools'][0]['parameters']['type'] === 'object'
            && $body['input'] === [
                ['type' => 'user_input', 'content' => [['type' => 'text', 'text' => 'Hi']]],
                ['type' => 'function_call', 'id' => 'fc_1', 'name' => 'get_help', 'arguments' => ['topic' => 'pricing'], 'signature' => 'sig'],
                ['type' => 'function_result', 'call_id' => 'fc_1', 'name' => 'get_help', 'result' => ['text' => '$49'], 'is_error' => false],
                ['type' => 'model_output', 'content' => [['type' => 'text', 'text' => 'It costs $49.']]],
            ];
    });
});

it('returns the function calls the model asks for', function () {
    Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
        'id' => 'int_2', 'status' => 'requires_action',
        'steps' => [['type' => 'function_call', 'id' => 'fc_9', 'name' => 'list_posts', 'arguments' => ['limit' => 3], 'signature' => 'abc']],
    ])]);

    $reply = app(GeminiAssistant::class)->respond('x', [['role' => 'user', 'text' => 'Hi']], []);

    expect($reply->text)->toBeNull()
        ->and($reply->functionCalls)->toEqual([new FunctionCall('fc_9', 'list_posts', ['limit' => 3], 'abc')]);
});

it('reports Gemini errors as the assistant being unavailable', function (int $status) {
    Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'secret detail']], $status)]);

    expect(fn () => app(GeminiAssistant::class)->respond('x', [['role' => 'user', 'text' => 'Hi']], []))
        ->toThrow(AssistantUnavailable::class);
})->with([400, 429, 500, 503]);
