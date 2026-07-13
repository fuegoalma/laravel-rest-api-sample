<?php

namespace Tests\Feature;

use Tests\TestCase;

class PermissionsTest extends TestCase
{
    /**
     * The catalog for the role builder: flat list of name + description.
     */
    public function testIndexReturnsCatalogForSuperAdmin(): void
    {
        $response = $this->getJson('/permissions');

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);
        // the catalog is ordered alphabetically by name, so these two are
        // checked as fragments present anywhere in the list, not by position
        $response->assertJsonFragment(['name' => 'role.manage']);
        $response->assertJsonFragment(['name' => 'album.soft-delete.any']);

        $this->assertNotSame('', $response->json('data.0.description'));
    }

    /**
     * Only `permission.index` (super admin) sees the catalog — an admin gets
     * the role list instead.
     */
    public function testIndexForbiddenForAdmin(): void
    {
        $this->actingAsUserWithRole('admin');

        $this->getJson('/permissions')->assertStatus(403);
    }

    public function testIndexForbiddenForBaseUser(): void
    {
        $this->actingAsUserWithRole(null);

        $this->getJson('/permissions')->assertStatus(403);
    }

    public function testIndexRequiresAuthentication(): void
    {
        $this->withoutToken()->getJson('/permissions')->assertStatus(401);
    }
}
