<?php

namespace App\Http\Controllers;

/**
 * @OA\Info(title="My API", version="1.0")
 */

abstract class Controller
{
    /**
     * @OA\Get(
     *     path="/api/ping",
     *     tags={"Default"},
     *     summary="Ping endpoint to verify API is up",
     *     @OA\Response(response="200", description="OK")
     * )
     */
    public function ping()
    {
        return response()->json(['message' => 'pong']);
    }
}

