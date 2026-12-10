<?php

namespace App\Exceptions;

use RuntimeException;

class LimitReachedException extends RuntimeException
{
    public function render($request)
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $this->getMessage()], 422);
        }
        return back()->withInput()->with('error', $this->getMessage());
    }
}
