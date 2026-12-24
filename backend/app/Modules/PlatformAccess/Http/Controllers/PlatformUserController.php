<?php

namespace App\Modules\PlatformAccess\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\PlatformAccess\Enums\InternalPermission;
use App\Modules\PlatformAccess\Http\Resources\PlatformUserResource;
use App\Modules\PlatformAccess\Queries\ListPlatformUsers;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class PlatformUserController extends Controller
{
    public function index(Request $request, ListPlatformUsers $list): AnonymousResourceCollection
    {
        Gate::authorize(InternalPermission::PlatformUsersView->value);
        $validated = $request->validate(['per_page' => ['sometimes', 'integer', 'between:1,100']]);

        return PlatformUserResource::collection($list->execute((int) ($validated['per_page'] ?? 25)));
    }
}
