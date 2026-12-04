<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleHostInertiaRequests extends Middleware
{
    public function rootView(Request $request): string
    {
        return 'workspace';
    }

    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'hostFixture' => 'Existing Inertia workspace',
        ];
    }
}
