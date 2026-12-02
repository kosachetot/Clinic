<?php

namespace App\Models;

use Laravel\Sanctum\PersonalAccessToken as SanctumPersonalAccessToken;

/**
 * Login tokens are stored in the Clinic database.
 * Without this, tokens of an HrisUser would be written to the HRIS database,
 * because Laravel uses the parent model's connection for related models.
 */
class PersonalAccessToken extends SanctumPersonalAccessToken
{
    public function getConnectionName()
    {
        return config('database.default');
    }
}
