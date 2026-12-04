<?php

namespace HoangPhamDev\LaravelQuickAdmin\Http\Controllers;

use HoangPhamDev\LaravelQuickAdmin\Services\SearchManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Throwable;

final class AdminSearchController
{
    public function __invoke(Request $request, SearchManager $search): JsonResponse
    {
        $headers = ['Cache-Control' => 'private, no-store'];
        $validator = Validator::make($request->query(), [
            'q' => ['nullable', 'string', 'max:'.SearchManager::MAX_LENGTH],
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422, $headers);
        }

        $query = trim($validator->validated()['q'] ?? '');
        $results = [];
        if (mb_strlen($query) >= SearchManager::MIN_LENGTH) {
            try {
                $results = $search->search($query, $request->user(config('lqa.guard')));
            } catch (Throwable $exception) {
                report($exception);

                return response()->json(['message' => __('Unable to search right now.')], 500, $headers);
            }
        }

        return response()->json(['query' => $query, 'results' => $results], headers: $headers);
    }
}
