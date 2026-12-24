<?php

namespace App\Modules\Analytics\Http\Requests;

use App\Modules\DeveloperPlatform\Models\WorkspaceApiKey;
use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use LogicException;

class AnalyticsRangeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $key = $this->attributes->get('api_key');
        $workspace = $this->attributes->get('workspace');

        if ($this->attributes->get('principal_type') !== 'api_key'
            || ! $key instanceof WorkspaceApiKey
            || ! $workspace instanceof Workspace
            || $this->user() instanceof User) {
            return false;
        }

        $routeWorkspace = $this->route('workspace');
        $routeWorkspaceId = $routeWorkspace instanceof Workspace
            ? $routeWorkspace->id
            : (is_string($routeWorkspace) ? $routeWorkspace : null);

        if ($routeWorkspaceId !== null && $routeWorkspaceId !== $key->workspace_id) {
            throw (new ModelNotFoundException)->setModel(Workspace::class, [$routeWorkspaceId]);
        }

        return $workspace->id === $key->workspace_id;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'period' => ['sometimes', Rule::in(['7d', '30d', '90d', 'custom'])],
            'from' => ['required_if:period,custom', 'date'],
            'to' => ['required_if:period,custom', 'date', 'after_or_equal:from'],
            'timezone' => ['sometimes', 'timezone:all'],
        ];
    }

    /** @return array{period: string, from: CarbonImmutable, to: CarbonImmutable, timezone: string} */
    public function range(): array
    {
        $data = $this->validated();
        $period = is_string($data['period'] ?? null) ? $data['period'] : '30d';
        $timezone = is_string($data['timezone'] ?? null) ? $data['timezone'] : 'UTC';

        if ($period === 'custom') {
            return [
                'period' => $period,
                'from' => CarbonImmutable::parse((string) $data['from'], $timezone)->startOfDay(),
                'to' => CarbonImmutable::parse((string) $data['to'], $timezone)->endOfDay(),
                'timezone' => $timezone,
            ];
        }

        $days = ['7d' => 7, '30d' => 30, '90d' => 90][$period];
        $to = CarbonImmutable::now($timezone)->endOfDay();

        return [
            'period' => $period,
            'from' => $to->subDays($days - 1)->startOfDay(),
            'to' => $to,
            'timezone' => $timezone,
        ];
    }

    public function workspace(): Workspace
    {
        $workspace = $this->attributes->get('workspace');

        return $workspace instanceof Workspace
            ? $workspace
            : throw new LogicException('Analytics authorization has not run.');
    }
}
