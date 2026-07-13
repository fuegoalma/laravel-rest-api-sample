<?php

namespace App\Contracts\Service;

/**
 * No user-specific methods beyond the generic CRUD contract today — kept as
 * its own interface (rather than consumers depending on {@see ApiServiceInterface}
 * directly) so a future user-only operation has somewhere to live without
 * widening what every other resource service must implement.
 */
interface UserServiceInterface extends ApiServiceInterface
{
}
