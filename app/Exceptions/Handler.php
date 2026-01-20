<?php

namespace App\Exceptions;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class Handler extends ExceptionHandler
{
    public static function handleNotFoundHttpException(NotFoundHttpException $e)
    {
        $locale = request()->header('locale') ?? config('app.locale');
        if (!in_array($locale, config('app.available_locales'))) {
            $locale  = config('app.fallback_locale');
        }
        app()->setLocale($locale);

        $modelName = 'Resource';

        if ($e->getPrevious() instanceof ModelNotFoundException) {
            $modelName = class_basename($e->getPrevious()->getModel());

            $response = [
                'success' => false,
                'message' => __($modelName .' not found'),
                'status_code' => 404,
            ];

            return response()->json($response, 404);
        }
        $response = [
            'success' => false,
            'message' => $e->getMessage(),
            'status_code' => $e->getStatusCode(),
        ];

        return response()->json($response, 404);
    }
}
