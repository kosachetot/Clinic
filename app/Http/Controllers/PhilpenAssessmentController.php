<?php

namespace App\Http\Controllers;

use App\Models\PhilpenAssessment;
use App\Support\Hris;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use App\Models\AnnualMedicalExam;
use Illuminate\Support\Facades\DB;
use App\Support\Audit;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PhilpenAssessmentController extends Controller
{
        public function index(Request $request): JsonResponse
    {
        $query = PhilpenAssessment::query();

        if ($request->filled('year')) {
            $query->where('year', (int) $request->input('year'));
        }

        if ($request->filled('division_id')) {
            $query->where('division_id', (int) $request->input('division_id'));
        }

        if ($request->filled('search')) {
            $term = '%'.$request->input('search').'%';

            $query->where(function ($q) use ($term) {
                $q->where('employee_name', 'like', $term)
                    ->orWhere('emp_id', 'like', $term)
                    ->orWhere('designation', 'like', $term);
            });
        }

        // "Missing AME" = no completed Annual Medical Exam for the same employee and year
        if ($request->input('missing') === 'ame') {
            $query->whereNotExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('annual_medical_exams')
                    ->whereColumn('annual_medical_exams.emp_id', 'philpen_assessments.emp_id')
                    ->whereColumn('annual_medical_exams.year', 'philpen_assessments.year')
                    ->where('annual_medical_exams.status', 'completed');
            });
        }

        $perPage = min(max((int) $request->input('per_page', 15), 1), 100);

        // Latest encoded first; id breaks ties between records saved in the same second
        $paginator = $query->orderByDesc('created_at')->orderByDesc('id')->paginate($perPage);

        $exams = AnnualMedicalExam::whereIn('emp_id', $paginator->getCollection()->pluck('emp_id'))
            ->whereIn('year', $paginator->getCollection()->pluck('year'))
            ->get()
            ->keyBy(fn ($e) => $e->emp_id.'-'.$e->year);

        // completed | pending | none
        $paginator->getCollection()->transform(function ($row) use ($exams) {
            $row->setAttribute('ame_status', $exams->get($row->emp_id.'-'.$row->year)?->status ?? 'none');

            return $row;
        });

        return response()->json($paginator);
    }

    public function store(Request $request): JsonResponse
{
    $data = $this->validated($request);
    $data['year'] = Carbon::parse($data['assessed_at'])->year;
    $data['division'] = Hris::divisionCodeById($data['division_id'] ?? null);
    $data = $this->withBloodPressure($data);

    if ($this->duplicateExists($data['emp_id'], $data['year'])) {
        return $this->duplicateResponse();
    }

    $assessment = PhilpenAssessment::create($data);
    Audit::log($request, 'create', $assessment, null, $assessment->toArray());

    return response()->json($assessment, 201);
}

    public function show(PhilpenAssessment $philpenAssessment): JsonResponse
    {
        return response()->json($philpenAssessment);
    }

    public function update(Request $request, PhilpenAssessment $philpenAssessment): JsonResponse
    {
        $data = $this->validated($request);
        $data['year'] = Carbon::parse($data['assessed_at'])->year;
        $data['division'] = Hris::divisionCodeById($data['division_id'] ?? null);
        $data = $this->withBloodPressure($data);

        if ($this->duplicateExists($data['emp_id'], $data['year'], $philpenAssessment->id)) {
            return $this->duplicateResponse();
        }

        $original = $philpenAssessment->getOriginal();
        $philpenAssessment->update($data);
        $changes = collect($philpenAssessment->getChanges())->except('updated_at')->all();

        if ($changes) {
            Audit::log($request, 'update', $philpenAssessment, \Illuminate\Support\Arr::only($original, array_keys($changes)), $changes);
        }

        return response()->json($philpenAssessment->fresh());
    }

    public function destroy(Request $request, PhilpenAssessment $philpenAssessment): JsonResponse
    {
        DB::transaction(function () use ($request, $philpenAssessment) {
            // Auto-created exam that was never filled in goes with the assessment
            $pending = AnnualMedicalExam::where('emp_id', $philpenAssessment->emp_id)
                ->where('year', $philpenAssessment->year)
                ->where('status', 'pending')
                ->first();

            if ($pending) {
                Audit::log($request, 'delete', $pending, $pending->toArray());
                $pending->delete();
            }

            Audit::log($request, 'delete', $philpenAssessment, $philpenAssessment->toArray());
            $philpenAssessment->delete();
        });

        return response()->json(['message' => 'Assessment deleted.']);
    }

    // Years that have at least one record (used by the Year filter)
    public function years(): JsonResponse
    {
        return response()->json(
            PhilpenAssessment::query()->distinct()->orderByDesc('year')->pluck('year')
        );
    }
    // Sign written in the Yes / No / IDK / Meds columns of the template
private const MARK = '✓';

private const SEX = ['male' => 'M', 'female' => 'F'];

// field => [Yes column, No column]
private const YES_NO = [
    'hx_ha_stroke_ckd' => ['I', 'J'],
    'family_history' => ['K', 'L'],
    'second_hand_smoke' => ['AF', 'AG'],
    'physically_active' => ['AJ', 'AK'],
    'fruit_veg_intake' => ['AL', 'AM'],
];

// field => [Yes, No, IDK, Meds columns]
private const ANSWER = [
    'hypertension' => ['M', 'N', 'O', 'P'],
    'diabetes' => ['V', 'W', 'X', 'Y'],
    'high_cholesterol' => ['Z', 'AA', 'AB', 'AC'],
];

private const BP_LABELS = [
    'normal' => 'Normal',
    'elevated' => 'Elevated',
    'stage1' => 'Stage 1',
    'stage2' => 'Stage 2',
    'severe' => 'Severe / Crisis',
];

private const BURNOUT_LABELS = [
    'fine' => 'Fine',
    'be_careful' => 'Be careful',
    'candidate' => 'Candidate',
    'burning_out' => 'Burning out',
];

public function export(Request $request): StreamedResponse
{
    // Same filters as the table on the page
    $query = PhilpenAssessment::query();

    if ($request->filled('year')) {
        $query->where('year', (int) $request->input('year'));
    }

    if ($request->filled('division_id')) {
        $query->where('division_id', (int) $request->input('division_id'));
    }

    if ($request->filled('search')) {
        $term = '%'.$request->input('search').'%';

        $query->where(function ($q) use ($term) {
            $q->where('employee_name', 'like', $term)
                ->orWhere('emp_id', 'like', $term)
                ->orWhere('designation', 'like', $term);
        });
    }

    if ($request->input('missing') === 'ame') {
        $query->whereNotExists(function ($q) {
            $q->select(DB::raw(1))
                ->from('annual_medical_exams')
                ->whereColumn('annual_medical_exams.emp_id', 'philpen_assessments.emp_id')
                ->whereColumn('annual_medical_exams.year', 'philpen_assessments.year')
                ->where('annual_medical_exams.status', 'completed');
        });
    }

    $rows = $query->orderBy('employee_name')->get();

    $spreadsheet = IOFactory::load(storage_path('app/templates/2026_Consolidated_PhilPEN_and_MH_template.xlsx'));
    $sheet = $spreadsheet->getActiveSheet();

    $year = $request->filled('year') ? (int) $request->input('year') : null;
    $sheet->setCellValue('A1', trim($year.' Health Risk Assessment and Mental Health Assessment'));

    $firstRow = 6;
    $lastFormattedRow = 137;
    $lastCol = 'AT';

    // Rows beyond the pre-formatted ones copy the style of the first data row
    for ($r = $lastFormattedRow + 1; $r <= $firstRow + $rows->count() - 1; $r++) {
        $sheet->duplicateStyle($sheet->getStyle("A{$firstRow}:{$lastCol}{$firstRow}"), "A{$r}:{$lastCol}{$r}");
    }

    foreach ($rows as $i => $row) {
        $r = $firstRow + $i;

        $sheet->setCellValue("A{$r}", $i + 1);
        $sheet->setCellValue("B{$r}", $row->emp_id);
        $this->text($sheet, "C{$r}", $row->employee_name);
        $this->text($sheet, "D{$r}", $row->designation);
        $this->text($sheet, "E{$r}", $row->division);
        $sheet->setCellValue("F{$r}", Date::PHPToExcel(Carbon::parse($row->assessed_at)));
        $sheet->setCellValue("G{$r}", self::SEX[$row->sex] ?? '');
        $sheet->setCellValue("H{$r}", $row->age);

        foreach (self::YES_NO as $field => [$yes, $no]) {
            if ($row->$field === true) {
                $sheet->setCellValue("{$yes}{$r}", self::MARK);
            } elseif ($row->$field === false) {
                $sheet->setCellValue("{$no}{$r}", self::MARK);
            }
        }

        foreach (self::ANSWER as $field => $columns) {
            $index = ['yes' => 0, 'no' => 1, 'idk' => 2, 'meds' => 3][$row->$field] ?? null;

            if ($index !== null) {
                $sheet->setCellValue("{$columns[$index]}{$r}", self::MARK);
            }
        }

        // Current and former count as users, "never" as no
        if ($row->tobacco_use) {
            $column = $row->tobacco_use === 'never' ? 'AE' : 'AD';
            $sheet->setCellValue("{$column}{$r}", self::MARK);
        }

        // Occasional and heavy count as drinkers, "none" as no
        if ($row->alcohol_intake) {
            $column = $row->alcohol_intake === 'none' ? 'AI' : 'AH';
            $sheet->setCellValue("{$column}{$r}", self::MARK);
        }

        foreach ([1 => 'Q', 2 => 'R', 3 => 'S'] as $n => $column) {
            $sys = $row->{"bp{$n}_systolic"};
            $dia = $row->{"bp{$n}_diastolic"};

            if ($sys !== null && $dia !== null) {
                $this->text($sheet, "{$column}{$r}", "{$sys}/{$dia}");
            }
        }

        if ($row->bp_avg_systolic !== null && $row->bp_avg_diastolic !== null) {
            $this->text($sheet, "T{$r}", "{$row->bp_avg_systolic}/{$row->bp_avg_diastolic}");
        }

        $this->text($sheet, "U{$r}", self::BP_LABELS[$row->bp_category] ?? '');
        $this->text($sheet, "AN{$r}", $row->bmi_status ? ucfirst($row->bmi_status) : '');
        $sheet->setCellValue("AO{$r}", $row->waist_cm);
        $sheet->setCellValue("AP{$r}", $row->srq_score);

        if ($row->needs_counselling !== null) {
            $this->text($sheet, "AQ{$r}", $row->needs_counselling ? 'Yes' : 'No');
        }

        $sheet->setCellValue("AR{$r}", $row->burnout_score);
        $this->text($sheet, "AS{$r}", self::BURNOUT_LABELS[$row->burnout_category] ?? '');
        $this->text($sheet, "AT{$r}", $row->remarks);
    }

    $filename = 'PhilPEN_and_MH_'.($year ?? 'all_years').'.xlsx';

    return response()->streamDownload(function () use ($spreadsheet) {
        (new Xlsx($spreadsheet))->save('php://output');
    }, $filename, [
        'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    ]);
}

// Always written as text, so a value starting with "=" can never become a formula
private function text(Worksheet $sheet, string $cell, ?string $value): void
{
    if ($value !== null && $value !== '') {
        $sheet->setCellValueExplicit($cell, $value, DataType::TYPE_STRING);
    }
}
    private function validated(Request $request): array
    {
        $yesNo = ['nullable', 'boolean'];
        $answer = ['nullable', Rule::in(['yes', 'no', 'idk', 'meds'])];

        return $request->validate([
            'emp_id' => ['required', 'integer', 'min:1'],
            'employee_name' => ['required', 'string', 'max:255'],
            'designation' => ['nullable', 'string', 'max:255'],
            'division_id' => ['nullable', 'integer', 'exists:hris.divisions,id'],
            'assessed_at' => ['required', 'date'],
            'sex' => ['required', Rule::in(['male', 'female'])],
            'age' => ['required', 'integer', 'between:18,100'],
            'hx_ha_stroke_ckd' => $yesNo,
            'family_history' => $yesNo,
            'hypertension' => $answer,
            'diabetes' => $answer,
            'high_cholesterol' => $answer,
            'tobacco_use' => ['nullable', Rule::in(['current', 'former', 'never'])],
            'second_hand_smoke' => $yesNo,
            'alcohol_intake' => ['nullable', Rule::in(['heavy', 'occasional', 'none'])],
            'physically_active' => $yesNo,
            'fruit_veg_intake' => $yesNo,
            'bmi_status' => ['nullable', Rule::in(['underweight', 'normal', 'overweight', 'obese'])],
            'waist_cm' => ['nullable', 'numeric', 'between:30,250'],
            'srq_score' => ['nullable', 'integer', 'between:0,30'],
            'needs_counselling' => $yesNo,
            'burnout_score' => ['nullable', 'integer', 'between:0,200'],
            'burnout_category' => ['nullable', Rule::in(['fine', 'be_careful', 'candidate', 'burning_out'])],
            'bp1' => ['nullable', 'string', 'regex:/^\d{2,3}\s*\/\s*\d{2,3}$/'],
            'bp2' => ['nullable', 'string', 'regex:/^\d{2,3}\s*\/\s*\d{2,3}$/'],
            'bp3' => ['nullable', 'string', 'regex:/^\d{2,3}\s*\/\s*\d{2,3}$/'],
            'remarks' => ['nullable', 'string', 'max:2000'],
            // TODO: set encoded_by from the logged-in user once token login is added
            'encoded_by' => ['nullable', 'string', 'max:100'],
        ]);
    }
    // Split "120/80" into systolic/diastolic, then classify:
    // a 1st reading within the baseline (config clinic.bp_baseline) is used as is; otherwise
    // a 2nd reading within the baseline is used as is; otherwise the 2nd and 3rd are averaged.
    // The category of the result still follows PhilpenAssessment::bpCategory.
    private function withBloodPressure(array $data): array
    {
        foreach ([1, 2, 3] as $i) {
            $raw = $data["bp{$i}"] ?? null;
            unset($data["bp{$i}"]); // walang column na "bp1", "bp2", "bp3"

            if ($raw && preg_match('/^(\d{2,3})\s*\/\s*(\d{2,3})$/', trim($raw), $m)) {
                $data["bp{$i}_systolic"] = (int) $m[1];
                $data["bp{$i}_diastolic"] = (int) $m[2];
            } else {
                $data["bp{$i}_systolic"] = null;
                $data["bp{$i}_diastolic"] = null;
            }
        }

        $baseline = $this->bpBaselineText();
        $first = $this->withinBpBaseline($data['bp1_systolic'], $data['bp1_diastolic']);

        // 1st reading within the baseline: that reading is the result, 2nd and 3rd are not needed
        if ($first === true) {
            return $this->bpResult($data, 1, [2, 3]);
        }

        if ($first === false) {
            // 1st reading is above the baseline: the 2nd reading is required
            if ($data['bp2_systolic'] === null) {
                throw ValidationException::withMessages(['bp2' => "Required because the 1st reading is above {$baseline}."]);
            }

            // 2nd reading within the baseline: that reading is the result, the 3rd is not needed
            if ($this->withinBpBaseline($data['bp2_systolic'], $data['bp2_diastolic'])) {
                return $this->bpResult($data, 2, [3]);
            }

            // 2nd reading is still above the baseline: the 3rd reading is required
            if ($data['bp3_systolic'] === null) {
                throw ValidationException::withMessages(['bp3' => "Required because the 2nd reading is above {$baseline}."]);
            }
        }

        $sys = array_filter([$data['bp2_systolic'], $data['bp3_systolic']], fn ($v) => $v !== null);
        $dia = array_filter([$data['bp2_diastolic'], $data['bp3_diastolic']], fn ($v) => $v !== null);

        $avgSys = $sys ? (int) round(array_sum($sys) / count($sys)) : null;
        $avgDia = $dia ? (int) round(array_sum($dia) / count($dia)) : null;

        $data['bp_avg_systolic'] = $avgSys;
        $data['bp_avg_diastolic'] = $avgDia;
        $data['bp_category'] = PhilpenAssessment::bpCategory($avgSys, $avgDia);

        return $data;
    }

    // Uses one reading as the result and clears the readings that are no longer needed
    private function bpResult(array $data, int $reading, array $clear): array
    {
        foreach ($clear as $i) {
            $data["bp{$i}_systolic"] = null;
            $data["bp{$i}_diastolic"] = null;
        }

        $data['bp_avg_systolic'] = $data["bp{$reading}_systolic"];
        $data['bp_avg_diastolic'] = $data["bp{$reading}_diastolic"];
        $data['bp_category'] = PhilpenAssessment::bpCategory($data['bp_avg_systolic'], $data['bp_avg_diastolic']);

        return $data;
    }

    // true = at or below the baseline in config/clinic.php, false = above it, null = no reading
    private function withinBpBaseline(?int $systolic, ?int $diastolic): ?bool
    {
        if ($systolic === null || $diastolic === null) {
            return null;
        }

        return $systolic <= config('clinic.bp_baseline.systolic')
            && $diastolic <= config('clinic.bp_baseline.diastolic');
    }

    private function bpBaselineText(): string
    {
        return config('clinic.bp_baseline.systolic').'/'.config('clinic.bp_baseline.diastolic');
    }

    private function duplicateExists(int $empId, int $year, ?int $ignoreId = null): bool
    {
        return PhilpenAssessment::where('emp_id', $empId)
            ->where('year', $year)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();
    }

    private function duplicateResponse(): JsonResponse
    {
        return response()->json([
            'message' => 'This employee already has an assessment for that year.',
        ], 422);
    }
}
