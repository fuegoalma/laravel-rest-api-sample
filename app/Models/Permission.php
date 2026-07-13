<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The catalog of role-grantable permission names. Rows are added/changed only
 * via migrations — the code is what enforces a permission, so the catalog's
 * lifecycle is the code's lifecycle (no create/update/delete API).
 */
class Permission extends Model
{
    /** create/update/delete roles — the "root" permission guarded by the last-holder invariant */
    public const string ROLE_MANAGE = 'role.manage';
    /** assign roles to users (privileged roles still require ROLE_MANAGE) */
    public const string ROLE_ASSIGN = 'role.assign';

    public $incrementing = false;

    protected $primaryKey = 'name';

    protected $keyType = 'string';

    public $timestamps = false;
}
