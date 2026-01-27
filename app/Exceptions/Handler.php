<?php

namespace App\Exceptions;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class Handler extends ExceptionHandler
{
    public static function handleNotFoundHttpException(NotFoundHttpException $e)
    {
        $modelName = 'Resource';

        if ($e->getPrevious() instanceof ModelNotFoundException) {
            $modelName = class_basename($e->getPrevious()->getModel());

            $response = [
                'success' => false,
                'error_message' => __($modelName .' not found'),
                'status_code' => 404,
            ];

            return response()->json($response, 404);
        }
        $response = [
            'success' => false,
            'error_message' => $e->getMessage(),
            'status_code' => $e->getStatusCode(),
        ];

        return response()->json($response, 404);
    }

    public static function handleNotAvailableDeleteException(NotAvailableDeleteException $e)
    {
        $response = [
            'success' => false,
            'error_message' => $e->getMessage(),
            'status_code' => 422,
        ];

        return response()->json($response, 422);
    }
}
