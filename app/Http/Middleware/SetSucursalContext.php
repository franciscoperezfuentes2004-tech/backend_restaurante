<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetSucursalContext
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $headerId  = $request->header('X-Sucursal-ID');
        $requested = (!empty($headerId) && is_numeric($headerId) && (int) $headerId > 0) ? (int) $headerId : null;
        $user = $request->user('sanctum') ?? $request->user();

        if ($user) {
            if ($user->role === 'super_admin') {
                if ($requested) {
                    app()->instance('current_sucursal_id', $requested);
                }
            } else {
                $own = (int) ($user->sucursal_id ?: 1);
                if ($requested && $requested !== $own) {
                    \Log::warning('Intento de cambio de sucursal por header', [
                        'user_id'   => $user->id,
                        'own'       => $own,
                        'requested' => $requested,
                    ]);
                }
                app()->instance('current_sucursal_id', $own);
            }
        } elseif ($requested) {
            app()->instance('current_sucursal_id', $requested);
        }

        return $next($request);
    }
}
