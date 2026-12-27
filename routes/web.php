<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

require __DIR__.'/web/public.php';

Route::middleware(['auth:sanctum', 'verified'])->group(function () {
    require __DIR__.'/web/account.php';
    require __DIR__.'/web/business.php';
    require __DIR__.'/web/knowledge.php';
    require __DIR__.'/web/points-moderation.php';
    require __DIR__.'/web/earn.php';
});

require __DIR__.'/web/pages.php';
