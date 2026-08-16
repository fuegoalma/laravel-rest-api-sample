<?php

namespace App\Providers;

use App\Contracts\Repository\AlbumRepositoryInterface;
use App\Contracts\Repository\PermissionRepositoryInterface;
use App\Contracts\Repository\PhotoRepositoryInterface;
use App\Contracts\Repository\RefreshTokenRepositoryInterface;
use App\Contracts\Repository\RoleRepositoryInterface;
use App\Contracts\Repository\UserRepositoryInterface;
use App\Contracts\Service\AccessControlInterface;
use App\Contracts\Service\AlbumServiceInterface;
use App\Contracts\Service\ApiServiceInterface;
use App\Contracts\Service\AuthServiceInterface;
use App\Contracts\Service\HealthServiceInterface;
use App\Contracts\Service\ImageEncoderInterface;
use App\Contracts\Service\ImageStorageInterface;
use App\Contracts\Service\JwtServiceInterface;
use App\Contracts\Service\PermissionServiceInterface;
use App\Contracts\Service\PhotoServiceInterface;
use App\Contracts\Service\RefreshTokenServiceInterface;
use App\Contracts\Service\RoleServiceInterface;
use App\Contracts\Service\TransactionRunnerInterface;
use App\Contracts\Service\UserServiceInterface;
use App\Http\Controllers\Api\RolesController;
use App\Http\Controllers\Api\UsersController;
use App\Http\Middleware\LoginRateLimiter;
use App\Repositories\AlbumRepository;
use App\Repositories\PermissionRepository;
use App\Repositories\PhotoRepository;
use App\Repositories\RefreshTokenRepository;
use App\Repositories\RoleRepository;
use App\Repositories\UserRepository;
use App\Services\AccessControlService;
use App\Services\AlbumService;
use App\Services\AuthService;
use App\Services\DbTransactionRunner;
use App\Services\HealthService;
use App\Services\ImagickWebpEncoder;
use App\Services\ImageStorage;
use App\Services\JwtService;
use App\Services\PermissionService;
use App\Services\PhotoService;
use App\Services\RefreshTokenService;
use App\Services\RoleService;
use App\Services\UserService;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\Local\LocalFilesystemAdapter;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // single source of JWT config: JwtService (access tokens) and the
        // JWT_REFRESH_TTL-driven RefreshTokenService both resolve through this
        $this->app->singleton(JwtService::class, static fn (): JwtService => new JwtService(
            secret: (string) config('jwt.secret'),
            ttl: (int) config('jwt.ttl'),
        ));
        $this->app->singleton(
            JwtServiceInterface::class,
            static fn ($app): JwtServiceInterface => $app->make(JwtService::class)
        );

        $this->app->when(RefreshTokenService::class)
            ->needs('$ttl')
            ->give(static fn () => (int) config('jwt.refresh_ttl'));
        $this->app->bind(RefreshTokenServiceInterface::class, RefreshTokenService::class);
        $this->app->bind(RefreshTokenRepositoryInterface::class, RefreshTokenRepository::class);
        $this->app->bind(PermissionRepositoryInterface::class, PermissionRepository::class);
        $this->app->bind(UserServiceInterface::class, UserService::class);

        // single source of rate-limiting config (brute-force protection on login)
        $this->app->when(LoginRateLimiter::class)
            ->needs('$maxAttempts')
            ->give(static fn () => (int) config('params.login_rate_limit_attempts'));
        $this->app->when(LoginRateLimiter::class)
            ->needs('$window')
            ->give(static fn () => (int) config('params.login_rate_limit_window'));

        // Photo storage behind Flysystem: local disk by default, rooted so
        // uploads/albums/<id>/<file>.webp is served straight from the public
        // web root (matches PhotoUrlBuilder's URL shape with no /storage/
        // prefix). Swap for an AwsS3V3Adapter to move uploads to S3 — no
        // application code changes, since everything depends on
        // FilesystemOperator. The testing environment roots this under
        // storage/ instead (see photoUploadRoot()) so uploads never touch
        // the public web root.
        $this->app->singleton(
            FilesystemOperator::class,
            static fn (): FilesystemOperator => new Filesystem(new LocalFilesystemAdapter(self::photoUploadRoot()))
        );

        // Upload encoding and upload storage are separate seams: what the bytes
        // look like versus where they end up. The bounding box and quality are
        // a published API contract (resources/openapi/openapi.yaml), so they
        // come from config/params.php and the encoder declares no defaults of
        // its own — dead wiring must not quietly re-introduce magic numbers.
        // ImagickWebpEncoderTest pins that the resolved encoder really carries
        // the configured values, which is what catches that wiring going dead.
        $this->app->singleton(
            ImageEncoderInterface::class,
            static fn (): ImageEncoderInterface => new ImagickWebpEncoder(
                maxWidth: (int) config('params.photo_max_width'),
                maxHeight: (int) config('params.photo_max_height'),
                quality: (int) config('params.photo_quality'),
            )
        );

        $this->app->singleton(ImageStorage::class);
        $this->app->singleton(
            ImageStorageInterface::class,
            static fn ($app): ImageStorageInterface => $app->make(ImageStorage::class)
        );

        // permission checks for the current user; concrete repositories autowire
        $this->app->bind(AccessControlInterface::class, AccessControlService::class);
        // atomic multi-row operations (RBAC mutations, user teardown) run through this
        $this->app->bind(TransactionRunnerInterface::class, DbTransactionRunner::class);

        // 'db' is a container-managed singleton already, so ConnectionInterface
        // resolves the default connection automatically
        $this->app->bind(ConnectionInterface::class, static fn () => DB::connection());

        // Each resource repository has its own contract (the generic CRUD shape
        // plus only what its consumers actually call), so services depend on an
        // interface and resolve without any contextual wiring — a service that
        // needs album-specific bulk methods simply asks for
        // AlbumRepositoryInterface instead of narrowing ApiRepositoryInterface
        // back down with a cast.
        $this->app->bind(AlbumRepositoryInterface::class, AlbumRepository::class);
        $this->app->bind(PhotoRepositoryInterface::class, PhotoRepository::class);
        $this->app->bind(UserRepositoryInterface::class, UserRepository::class);
        $this->app->bind(RoleRepositoryInterface::class, RoleRepository::class);

        $this->app->bind(AlbumServiceInterface::class, AlbumService::class);
        $this->app->bind(PhotoServiceInterface::class, PhotoService::class);
        $this->app->bind(RoleServiceInterface::class, RoleService::class);
        $this->app->bind(AuthServiceInterface::class, AuthService::class);
        $this->app->bind(HealthServiceInterface::class, HealthService::class);
        $this->app->bind(PermissionServiceInterface::class, PermissionService::class);

        // UsersController/RolesController type-hint the generic
        // ApiServiceInterface (their base class's constructor parameter, like
        // Yii2's ApiController) rather than a concrete interface, so they
        // need contextual binding too. AlbumsController/PhotosController
        // instead type-hint their own concrete *ServiceInterface directly and
        // forward it to the parent constructor, which resolves without any
        // binding here.
        $this->app->when(UsersController::class)->needs(ApiServiceInterface::class)->give(UserService::class);
        $this->app->when(RolesController::class)->needs(ApiServiceInterface::class)->give(RoleService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // We already have our own {success,data,code} envelope
        // (WrapJsonEnvelope); without this, a controller action that returns
        // a JsonResource directly (resolved via Route::toResponse()) gets an
        // extra automatic {"data": ...} wrap on top of it.
        JsonResource::withoutWrapping();
    }

    public static function photoUploadRoot(): string
    {
        // Keyed off the DB connection rather than app()->environment('testing'):
        // the test run is precisely the one wired to the isolated mysql_testing
        // database (phpunit.xml), and rooting uploads under storage/ there keeps
        // test artifacts out of the public web root. Every other run serves
        // uploads straight from public/uploads/albums so PhotoUrlBuilder's URLs
        // resolve with no /storage/ prefix.
        return config('database.default') === 'mysql_testing'
            ? storage_path('app/testing/uploads/albums')
            : public_path('uploads/albums');
    }
}
