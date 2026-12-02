<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\HasApiTokens;

/**
 * A login account from the HRIS database. Read only: the Clinic system never writes to HRIS.
 * Its API tokens are kept in the Clinic database (see PersonalAccessToken).
 */
class HrisUser extends Authenticatable
{
    use HasApiTokens;

    protected $connection = 'hris';

    protected $table = 'users';

    protected $hidden = ['password', 'remember_token', 'seckey'];

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    // Only the clinic staff listed in config/clinic.php may use this system
    public function canUseClinic(): bool
    {
        return $this->isActive()
            && in_array((int) $this->id, config('clinic.allowed_user_ids', []), true);
    }

    // The employee record behind this account (first name, surname, photo)
    public function employee(): ?object
    {
        return DB::connection('hris')->table('hris_main')->where('id', $this->emp_id)->first();
    }

    public function fullName(?object $employee = null): string
    {
        $employee ??= $this->employee();
        $name = $employee ? trim(($employee->first_name ?? '').' '.($employee->sur_name ?? '')) : '';

        return $name !== '' ? $name : (string) $this->username;
    }
}
