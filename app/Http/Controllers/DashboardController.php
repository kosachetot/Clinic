<?php

namespace App\Http\Controllers;

use App\Models\AnnualMedicalExam;
use App\Models\PhilpenAssessment;
use App\Support\Hris;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class DashboardController extends Controller
{
    public function stats(Request $request): JsonResponse
    {
        $years = PhilpenAssessment::query()->pluck('year')
        ->merge(AnnualMedicalExam::where('status', 'completed')->pluck('year'))
        ->unique()->sortDesc()->values();

        $year = (int) $request->input('year', $years->first() ?? now()->year);

        $philpen = PhilpenAssessment::where('year', $year)->get();
        $ame = AnnualMedicalExam::where('year', $year)->where('status', 'completed')->get();

        $divisions = Hris::divisionsWithHeadcount();
        $totalRegular = Hris::regularCount();

        return response()->json([
            'year' => $year,
            'available_years' => $years,
            'summary' => [
                'total_regular' => $totalRegular,
                'divisions' => $divisions,
            ],
            'philpen' => $this->philpenStats($philpen, $divisions),
            'ame' => $this->ameStats($ame, $divisions, $totalRegular),
            'completion' => $this->counts($this->completionGroups($philpen, $ame)),
        ]);
    }

    /**
     * Names behind the coverage charts: every active regular employee, marked
     * whether they have a PhilPEN assessment (type=philpen) or a completed
     * annual medical exam (type=ame) for the year.
     */
    public function coverage(Request $request): JsonResponse
    {
        $data = $request->validate([
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'type' => ['required', 'in:philpen,ame'],
        ]);

        $recorded = $data['type'] === 'philpen'
            ? PhilpenAssessment::where('year', $data['year'])->pluck('emp_id')
            : AnnualMedicalExam::where('year', $data['year'])->where('status', 'completed')->pluck('emp_id');

        $recorded = $recorded->map(fn ($id) => (int) $id)->flip();

        $employees = Hris::regularEmployees()
            ->select([
                'i.emp_id', 'd.office as division_office', 'p.position',
                'm.sur_name', 'm.first_name', 'm.middle_name', 'm.suffix_name',
            ])
            ->orderBy('m.sur_name')
            ->orderBy('m.first_name')
            ->get()
            ->map(fn ($row) => [
                'emp_id' => (int) $row->emp_id,
                'name' => Hris::formatName($row),
                'division' => Hris::divisionCode($row->division_office),
                'position' => $row->position ?: null,
                'recorded' => $recorded->has((int) $row->emp_id),
            ])
            ->values();

        return response()->json([
            'year' => (int) $data['year'],
            'type' => $data['type'],
            'employees' => $employees,
        ]);
    }

    /**
     * Names behind every other chart, built from the same groups the stats count,
     * so a list always matches its number on the chart.
     *
     * groups: { group: { part: [emp_id, ...] } }, people: { emp_id: name, division, position, age }
     * Group and part names are the keys used in the stats response.
     */
    public function members(Request $request): JsonResponse
    {
        $data = $request->validate([
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
        ]);

        $philpen = PhilpenAssessment::where('year', $data['year'])->get();
        $ame = AnnualMedicalExam::where('year', $data['year'])->where('status', 'completed')->get();

        $groups = $this->philpenGroups($philpen)
            + $this->ameGroups($ame)
            + ['completion' => $this->completionGroups($philpen, $ame)];

        $people = [];
        foreach ($ame->concat($philpen) as $row) {
            $people[(int) $row->emp_id] = [
                'name' => $row->employee_name,
                'division' => $row->division,
                'position' => $row->designation,
                'age' => $row->age,
            ];
        }

        return response()->json([
            'year' => (int) $data['year'],
            'groups' => $this->empIds($groups),
            'people' => (object) $people,
        ]);
    }

    private function philpenStats(Collection $rows, array $divisions): array
    {
        $coverage = [];
        foreach ($divisions as $division) {
            $assessed = $rows->where('division_id', $division['id'])->count();

            $coverage[$division['code']] = [
                'assessed' => $assessed,
                'not_assessed' => max($division['count'] - $assessed, 0),
            ];
        }

        $groups = $this->counts($this->philpenGroups($rows));

        return [
            'total' => $rows->count(),
            'coverage_by_division' => $coverage,
            'family_history' => $groups['family_history'],
            'tobacco' => $groups['tobacco'] + ['second_hand' => $groups['second_hand']['yes']],
            'alcohol' => $groups['alcohol'],
            'physical_activity' => $groups['physical_activity'],
            'fruit_veg_intake' => $groups['fruit_veg_intake'],
            'needs_counselling' => $groups['needs_counselling']['yes'],
            'burnout' => $groups['burnout'],
            'hypertension' => $groups['hypertension'] + ['by_age_group' => $groups['hypertension_by_age']],
            'blood_pressure' => $groups['blood_pressure'] + [
                'not_recorded' => $rows->filter(fn ($r) => $r->bp_category === null)->count(),
            ],
        ];
    }

    /** PhilPEN records split into the parts of each chart */
    private function philpenGroups(Collection $rows): array
    {
        $where = fn (callable $test): Collection => $rows->filter($test)->values();

        // "Meds" means the person is on medication, so it counts as having the condition
        $withHypertension = $where(fn ($r) => in_array($r->hypertension, ['yes', 'meds'], true));

        return [
            'family_history' => [
                'yes' => $where(fn ($r) => $r->family_history === true),
                'no' => $where(fn ($r) => $r->family_history === false),
            ],
            'tobacco' => [
                'current' => $where(fn ($r) => $r->tobacco_use === 'current'),
                'former_or_never' => $where(fn ($r) => in_array($r->tobacco_use, ['former', 'never'], true)),
            ],
            'second_hand' => [
                'yes' => $where(fn ($r) => $r->second_hand_smoke === true),
            ],
            'alcohol' => [
                'heavy' => $where(fn ($r) => $r->alcohol_intake === 'heavy'),
                'occasional_or_none' => $where(fn ($r) => in_array($r->alcohol_intake, ['occasional', 'none'], true)),
            ],
            'physical_activity' => [
                'active' => $where(fn ($r) => $r->physically_active === true),
                'inactive' => $where(fn ($r) => $r->physically_active === false),
            ],
            'fruit_veg_intake' => [
                'adequate' => $where(fn ($r) => $r->fruit_veg_intake === true),
                'inadequate' => $where(fn ($r) => $r->fruit_veg_intake === false),
            ],
            'needs_counselling' => [
                'yes' => $where(fn ($r) => $r->needs_counselling === true),
            ],
            'burnout' => [
                'fine' => $where(fn ($r) => $r->burnout_category === 'fine'),
                'be_careful' => $where(fn ($r) => $r->burnout_category === 'be_careful'),
                'candidate' => $where(fn ($r) => $r->burnout_category === 'candidate'),
                'burning_out' => $where(fn ($r) => $r->burnout_category === 'burning_out'),
            ],
            'hypertension' => [
                'with' => $withHypertension,
                'without' => $where(fn ($r) => $r->hypertension === 'no'),
            ],
            'hypertension_by_age' => $this->byAgeGroup($withHypertension),
            'blood_pressure' => [
                'normal' => $where(fn ($r) => $r->bp_category === 'normal'),
                'elevated' => $where(fn ($r) => $r->bp_category === 'elevated'),
                'stage1' => $where(fn ($r) => $r->bp_category === 'stage1'),
                'stage2' => $where(fn ($r) => $r->bp_category === 'stage2'),
                'severe' => $where(fn ($r) => $r->bp_category === 'severe'),
            ],
        ];
    }

    private function ameStats(Collection $rows, array $divisions, int $totalRegular): array
    {
        $byDivision = [];
        foreach ($divisions as $division) {
            $with = $rows->where('division_id', $division['id'])->count();

            $byDivision[$division['code']] = [
                'with_ame' => $with,
                'without_ame' => max($division['count'] - $with, 0),
            ];
        }

        $groups = $this->counts($this->ameGroups($rows));

        return [
            'total' => $rows->count(),
            'coverage' => [
                'with_ame' => $rows->count(),
                'without_ame' => max($totalRegular - $rows->count(), 0),
            ],
            'by_division' => $byDivision,
            'sex' => $groups['sex'],
            'diabetes' => $groups['diabetes'] + ['by_age_group' => $groups['diabetes_by_age']],
            'cholesterol' => $groups['cholesterol'] + ['by_age_group' => $groups['cholesterol_by_age']],
            // Number of employees with an abnormal result per test
            'lipid_profile' => $groups['lipid_profile'],
        ];
    }

    /** Completed medical exams split into the parts of each chart */
    private function ameGroups(Collection $rows): array
    {
        $lab = config('clinic.lab');
        $where = fn (callable $test): Collection => $rows->filter($test)->values();

        $withHba1c = $where(fn ($r) => $r->hba1c !== null);
        $withCholesterol = $where(fn ($r) => $r->cholesterol !== null);

        $diabetes = $withHba1c->filter(fn ($r) => $r->hba1c > $lab['hba1c_max'])->values();
        $highCholesterol = $withCholesterol->filter(fn ($r) => $r->cholesterol >= $lab['cholesterol_max'])->values();

        return [
            'sex' => [
                'male' => $where(fn ($r) => $r->sex === 'male'),
                'female' => $where(fn ($r) => $r->sex === 'female'),
            ],
            'diabetes' => [
                'with' => $diabetes,
                'normal' => $withHba1c->diff($diabetes)->values(),
            ],
            'diabetes_by_age' => $this->byAgeGroup($diabetes),
            'cholesterol' => [
                'high' => $highCholesterol,
                'normal' => $withCholesterol->diff($highCholesterol)->values(),
            ],
            'cholesterol_by_age' => $this->byAgeGroup($highCholesterol),
            'lipid_profile' => [
                'cholesterol' => $highCholesterol,
                'triglyceride' => $where(fn ($r) => $r->triglyceride !== null && $r->triglyceride >= $lab['triglyceride_max']),
                'hdl' => $where(fn ($r) => $r->hdl !== null && $r->hdl <= $lab['hdl_min']),
                'ldl' => $where(fn ($r) => $r->ldl !== null && $r->ldl >= $lab['ldl_max']),
            ],
        ];
    }

    /** Employees (not records) by what they have completed this year */
    private function completionGroups(Collection $philpen, Collection $ame): array
    {
        $philpenIds = $philpen->pluck('emp_id')->map(fn ($id) => (int) $id)->unique()->values();
        $ameIds = $ame->pluck('emp_id')->map(fn ($id) => (int) $id)->unique()->values();

        return [
            'philpen_total' => $philpenIds,
            'ame_total' => $ameIds,
            'complete' => $philpenIds->intersect($ameIds)->values(),
            'philpen_only' => $philpenIds->diff($ameIds)->values(),
            'ame_only' => $ameIds->diff($philpenIds)->values(),
        ];
    }

    private function byAgeGroup(Collection $rows): array
    {
        $result = [];

        foreach (config('clinic.age_groups') as $label => [$min, $max]) {
            $result[$label] = $rows->filter(fn ($r) => $r->age >= $min && $r->age <= $max)->values();
        }

        return $result;
    }

    /** Same nested groups with each list replaced by its size */
    private function counts(array $groups): array
    {
        return array_map(
            fn ($value) => $value instanceof Collection ? $value->count() : $this->counts($value),
            $groups
        );
    }

    /** Same nested groups with each list replaced by its employee ids */
    private function empIds(array $groups): array
    {
        return array_map(
            fn ($value) => $value instanceof Collection
                ? $value->map(fn ($r) => is_object($r) ? (int) $r->emp_id : (int) $r)->values()->all()
                : $this->empIds($value),
            $groups
        );
    }
}
