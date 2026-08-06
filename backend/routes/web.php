<?php

use Illuminate\Support\Facades\Route;

Route::get('/', fn() => response()->json(['status' => 'DGTT Hub API', 'version' => '1.0']));
