<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PhilpenAssessment extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'assessed_at' => 'date:Y-m-d',
            'hx_ha_stroke_ckd' => 'boolean',
            'family_history' => 'boolean',
            'second_hand_smoke' => 'boolean',
            'physically_active' => 'boolean',
            'fruit_veg_intake' => 'boolean',
            'high_fat_salt_sugar' => 'boolean',
            'needs_counselling' => 'boolean',
            'waist_cm' => 'float',
        ];
    }

    protected $appends = ['bp1', 'bp2', 'bp3'];

public function getBp1Attribute(): ?string
{
    return $this->bpText(1);
}

public function getBp2Attribute(): ?string
{
    return $this->bpText(2);
}

public function getBp3Attribute(): ?string
{
    return $this->bpText(3);
}

private function bpText(int $i): ?string
{
    $s = $this->getAttribute("bp{$i}_systolic");
    $d = $this->getAttribute("bp{$i}_diastolic");

    return $s !== null && $d !== null ? "{$s}/{$d}" : null;
}
    public static function bpCategory(?int $sys, ?int $dia): ?string
{
    if ($sys === null || $dia === null) {
        return null;
    }

    if ($sys > 180 || $dia > 120) {
        return 'severe';
    }
    if ($sys >= 140 || $dia >= 90) {
        return 'stage2';
    }
    if ($sys >= 130 || $dia >= 80) {
        return 'stage1';
    }
    if ($sys >= 120) {
        return 'elevated'; // diastolic < 80 na rito
    }

    return 'normal';
}
}
