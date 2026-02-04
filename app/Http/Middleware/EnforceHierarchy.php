<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use App\Core\Services\Auth\HierarchyService;
use Illuminate\Support\Facades\Auth;

class EnforceHierarchy
{
    private HierarchyService $hierarchyService;

    public function __construct(HierarchyService $hierarchyService)
    {
        $this->hierarchyService = $hierarchyService;
    }

    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): mixed
    {
        if (!Auth::check()) {
            return redirect()->route('login');
        }

        $user = Auth::user();

        // Super Admin bypass
        if ($user->hasRole('SADM')) {
            return $next($request);
        }

        // Check if request contains hierarchy_unit_id or school_id parameter
        $hierarchyUnitId = $request->route('hierarchy_unit_id') ?? $request->route('school_id') ?? $request->input('hierarchy_unit_id') ?? $request->input('school_id');

        if ($hierarchyUnitId && !$this->hierarchyService->canAccessUnit($user, $hierarchyUnitId)) {
            abort(403, 'Unauthorized access. This resource is outside your organizational hierarchy.');
        }

        // Validate hierarchy boundary
        if ($hierarchyUnitId && !$this->hierarchyService->validateHierarchyBoundary($user, $hierarchyUnitId)) {
            abort(403, 'Hierarchy violation. You cannot access resources at higher organizational levels.');
        }

        return $next($request);
    }
}