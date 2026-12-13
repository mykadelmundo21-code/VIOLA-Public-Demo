<?php

use Illuminate\Support\Facades\Route;

Route::get('/{path?}', function (?string $path = null) {
    $portalIndex = public_path('portal/index.html');

    abort_unless(is_file($portalIndex), 404);

    return response()->file($portalIndex);
})->where('path', '^(?!api(?:/|$)).*');
