<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use App\Core\Services\Audit\AuditService;
use Illuminate\Support\Facades\Auth;

/**
 * Audit Middleware
 * 
 * Logs all requests to sensitive routes
 * Must be applied to all routes handling teacher data, credits, promotions
 */
class AuditMiddleware
{
    private AuditService $audit;

    public function __construct(AuditService $audit)
    {
        $this->audit = $audit;
    }

    public function handle(Request $request, Closure $next)
    {
        if (!Auth::check()) {
            return $next($request);
        }

        $user = Auth::user();
        $action = $this->extractAction($request);

        // Log request
        $this->audit->logGranted(
            $user,
            $action,
            $this->extractResourceType($request),
            $this->extractResourceId($request)
        );

        return $next($request);
    }

    private function extractAction(Request $request): string
    {
        $route = $request->route();
        if (!$route) {
            return 'unknown';
        }

        // Extract action from route name or controller
        $name = $route->getName();
        if ($name) {
            return $name;
        }

        $action = $route->getActionName();
        return class_basename($action);
    }

    private function extractResourceType(Request $request): ?string
    {
        // Extract from route parameters
        $parameters = $request->route()?->parameters() ?? [];
        
        foreach ($parameters as $key => $value) {
            if (is_object($value)) {
                return class_basename(get_class($value));
            }
        }

        return null;
    }

    private function extractResourceId(Request $request): ?int
    {
        $parameters = $request->route()?->parameters() ?? [];
        
        foreach ($parameters as $key => $value) {
            if (is_numeric($value)) {
                return (int) $value;
            }
            if (is_object($value) && isset($value->id)) {
                return $value->id;
            }
        }

        return null;
    }
}