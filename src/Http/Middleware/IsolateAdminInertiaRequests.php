<?php

namespace HoangPhamDev\LaravelQuickAdmin\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Inertia\ResponseFactory;
use Symfony\Component\HttpFoundation\Response;

class IsolateAdminInertiaRequests
{
    public function __construct(
        private readonly HandleAdminInertiaRequests $middleware,
        private readonly ResponseFactory $inertia,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $hostProps = $this->inertia->getShared();
        $this->inertia->flushShared();

        try {
            return $this->middleware->handle($request, function (Request $request) use ($next): Response {
                $response = $next($request);
                $status = $response->getStatusCode();

                if ($request->expectsJson() || !in_array($status, [403, 404, 500], true)
                    || ($status === 500 && config('app.debug'))) {
                    return $response;
                }

                return $this->inertia->render('error', ['status' => $status])
                    ->toResponse($request)
                    ->setStatusCode($status);
            });
        } finally {
            $this->inertia->flushShared();
            $this->inertia->share($hostProps);
        }
    }
}
