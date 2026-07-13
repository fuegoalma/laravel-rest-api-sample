<?php

namespace App\Http\Controllers\Api;

use App\Contracts\Service\AccessControlInterface;
use App\Contracts\Service\PermissionServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Resources\PermissionResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Read-only permission catalog (`GET /permissions`) for the role-composition
 * UI. Permissions are migration-managed, so there is no create/update/delete.
 */
class PermissionsController extends Controller
{
    public function __construct(
        private readonly PermissionServiceInterface $service,
        private readonly AccessControlInterface $access,
    ) {
    }

    public function index(): AnonymousResourceCollection
    {
        $this->access->requirePermission('permission.index');

        return PermissionResource::collection($this->service->getAll());
    }
}
