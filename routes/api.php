<?php

use App\Http\Controllers\Api\AlbumsController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DocsController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\PermissionsController;
use App\Http\Controllers\Api\PhotosController;
use App\Http\Controllers\Api\RolesController;
use App\Http\Controllers\Api\UsersController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API routes
|--------------------------------------------------------------------------
|
| Mirrors the routing shape of the original Yii2 implementation's
| config/url_rules.php (fuegoalma/yii2-rest-api-sample): explicit routes for
| anything that doesn't follow the plain REST shape are registered before the
| generic apiResource() calls, since Laravel matches routes in registration
| order and a wildcard resource route (e.g. `users/{id}`) would otherwise
| swallow a literal path like `users/me`.
|
*/

// interactive API documentation (Swagger UI + the raw OpenAPI spec), public
Route::get('docs', [DocsController::class, 'index'])->name('docs.index');
Route::get('docs/openapi.yaml', [DocsController::class, 'spec'])->name('docs.spec');

Route::get('health', [HealthController::class, 'index']);

Route::prefix('auth')->middleware('login.throttle')->group(function (): void {
    Route::post('login', [AuthController::class, 'login'])->name('auth.login');
    Route::post('register', [AuthController::class, 'register'])->name('auth.register');
    Route::post('refresh', [AuthController::class, 'refresh'])->name('auth.refresh');
    Route::post('logout', [AuthController::class, 'logout'])->name('auth.logout');
    Route::post('logout-all', [AuthController::class, 'logoutAll'])->name('auth.logout-all');
});

Route::middleware('jwt.auth')->group(function (): void {
    // the current user: profile, and the caller's roles + permissions for the client UI
    Route::get('users/me', [UsersController::class, 'me']);
    Route::get('users/me/permissions', [UsersController::class, 'mePermissions']);

    // role assignments are a child resource of users
    Route::get('users/{id}/roles', [UsersController::class, 'roles'])->whereNumber('id');
    Route::put('users/{id}/roles', [UsersController::class, 'setRoles'])->whereNumber('id');

    // the caller's own albums ("my albums" page)
    Route::get('albums/my', [AlbumsController::class, 'my']);
    // lifting a pseudo-deletion after review
    Route::post('albums/{id}/restore', [AlbumsController::class, 'restore'])->whereNumber('id');

    // photos are nested under their album for listing and creation
    Route::get('albums/{albumId}/photos', [PhotosController::class, 'index'])->whereNumber('albumId');
    Route::post('albums/{albumId}/photos', [PhotosController::class, 'store'])->whereNumber('albumId');

    // the permission catalog is read-only (permissions live in migrations)
    Route::get('permissions', [PermissionsController::class, 'index']);

    Route::apiResource('users', UsersController::class)->parameters(['users' => 'id']);
    Route::apiResource('albums', AlbumsController::class)->parameters(['albums' => 'id']);
    Route::apiResource('roles', RolesController::class)->parameters(['roles' => 'id']);

    // photos/<id> for view/update/delete only — no flat collection
    Route::apiResource('photos', PhotosController::class)
        ->parameters(['photos' => 'id'])
        ->only(['show', 'update', 'destroy']);
});
