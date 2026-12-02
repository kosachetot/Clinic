<?php

namespace App\Http\Controllers;

use App\Models\AnnualMedicalExam;
use App\Support\Hris;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use App\Models\PhilpenAssessment;
use Illuminate\Support\Facades\DB;
use App\Support\Audit;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AnnualMedicalExamController extends Controller
{
       public function index(Request $request): JsonResponse
    {
        $query = AnnualMedicalExam::query();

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

        // "Missing PPA" = no PhilPEN assessment for the same employee and year
        if ($request->input('missing') === 'ppa') {
            $query->whereNotExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('philpen_assessments')
                    ->whereColumn('philpen_assessments.emp_id', 'annual_medical_exams.emp_id')
                    ->whereColumn('philpen_assessments.year', 'annual_medical_exams.year');
            });
        }

        $perPage = min(max((int) $request->input('per_page', 15), 1), 100);

        // Latest encoded first; id breaks ties between records saved in the same second
        $paginator = $query->orderByDesc('created_at')->orderByDesc('id')->paginate($perPage);

        $ppa = PhilpenAssessment::whereIn('emp_id', $paginator->getCollection()->pluck('emp_id'))
            ->whereIn('year', $paginator->getCollection()->pluck('year'))
            ->get()
            ->keyBy(fn ($p) => $p->emp_id.'-'.$p->year);

        // done | none
        $paginator->getCollection()->transform(function ($row) use ($ppa) {
            $row->setAttribute('has_ppa', $ppa->has($row->emp_id.'-'.$row->year) ? 'done' : 'none');

            return $row;
        });

        return response()->json($paginator);
    }

    public function store(Request $request): JsonResponse
{
    $data = $this->validated($request);
    $data['year'] = Carbon::parse($data['exam_date'])->year;
    $data['division'] = Hris::divisionCodeById($data['division_id'] ?? null);
    $data['status'] = 'completed';

    $existing = AnnualMedicalExam::where('emp_id', $data['emp_id'])
        ->where('year', $data['year'])
        ->first();

   if ($existing && $existing->status === 'pending') {
    $original = $existing->getOriginal();
    $existing->update($data);
    $changes = collect($existing->getChanges())->except('updated_at')->all();
    Audit::log($request, 'update', $existing, \Illuminate\Support\Arr::only($original, array_keys($changes)), $changes);

    return response()->json($existing->fresh(), 201);
    }

    if ($existing) {
        return $this->duplicateResponse();
    }

    $exam = AnnualMedicalExam::create($data);
    Audit::log($request, 'create', $exam, null, $exam->toArray());

    return response()->json($exam, 201);
}

    public function show(AnnualMedicalExam $annualMedicalExam): JsonResponse
    {
        return response()->json($annualMedicalExam);
    }

        public function update(Request $request, AnnualMedicalExam $annualMedicalExam): JsonResponse
    {
        $data = $this->validated($request);
        $data['year'] = Carbon::parse($data['exam_date'])->year;
        $data['division'] = Hris::divisionCodeById($data['division_id'] ?? null);
        $data['status'] = 'completed';

        if ($this->duplicateExists($data['emp_id'], $data['year'], $annualMedicalExam->id)) {
            return $this->duplicateResponse();
        }

        $original = $annualMedicalExam->getOriginal();
        $annualMedicalExam->update($data);
        $changes = collect($annualMedicalExam->getChanges())->except('updated_at')->all();

        if ($changes) {
            Audit::log($request, 'update', $annualMedicalExam, \Illuminate\Support\Arr::only($original, array_keys($changes)), $changes);
        }

        return response()->json($annualMedicalExam->fresh());
    }

    public function destroy(Request $request, AnnualMedicalExam $annualMedicalExam): JsonResponse
    {
        DB::transaction(function () use ($request, $annualMedicalExam) {
            $ppa = PhilpenAssessment::where('emp_id', $annualMedicalExam->emp_id)
                ->where('year', $annualMedicalExam->year)
                ->first();

            if ($ppa) {
                Audit::log($request, 'delete', $ppa, $ppa->toArray());
                $ppa->delete();
            }

            Audit::log($request, 'delete', $annualMedicalExam, $annualMedicalExam->toArray());
            $annualMedicalExam->delete();
        });

        return response()->json(['message' => 'Annual medical exam deleted.']);
    }

    // Years that have at least one record (used by the Year filter)
    public function years(): JsonResponse
    {
        return response()->json(
            AnnualMedicalExam::query()->distinct()->orderByDesc('year')->pluck('year')
        );
    }
    public function export(Request $request): StreamedResponse
{
    // Same filters as the table on the page
    $query = AnnualMedicalExam::query();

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

    if ($request->input('missing') === 'ppa') {
        $query->whereNotExists(function ($q) {
            $q->select(DB::raw(1))
                ->from('philpen_assessments')
                ->whereColumn('philpen_assessments.emp_id', 'annual_medical_exams.emp_id')
                ->whereColumn('philpen_assessments.year', 'annual_medical_exams.year');
        });
    }

    $rows = $query->orderBy('employee_name')->get();

    $spreadsheet = IOFactory::load(storage_path('app/templates/Annual_Medical_Exam_2026_template.xlsx'));
    $sheet = $spreadsheet->getActiveSheet();

    $firstRow = 2;
    $lastFormattedRow = 96;
    $lastCol = 'N';

    // Rows beyond the template's own rows copy the style of the first data row
    for ($r = $lastFormattedRow + 1; $r <= $firstRow + $rows->count() - 1; $r++) {
        $sheet->duplicateStyle($sheet->getStyle("A{$firstRow}:{$lastCol}{$firstRow}"), "A{$r}:{$lastCol}{$r}");
    }

    foreach ($rows as $i => $row) {
        $r = $firstRow + $i;

        $this->text($sheet, "A{$r}", $row->employee_name);
        $sheet->setCellValue("B{$r}", $row->emp_id);
        $this->text($sheet, "C{$r}", $row->division);
        $this->text($sheet, "D{$r}", ['male' => 'M', 'female' => 'F'][$row->sex] ?? '');
        $sheet->setCellValue("E{$r}", $row->age);

        // A pending exam has no date yet
        if ($row->exam_date) {
            $sheet->setCellValue("F{$r}", Date::PHPToExcel($row->exam_date));
        }

        $sheet->setCellValue("G{$r}", $row->glucose);
        $sheet->setCellValue("H{$r}", $row->hba1c);
        $sheet->setCellValue("I{$r}", $row->cholesterol);
        $sheet->setCellValue("J{$r}", $row->triglyceride);
        $sheet->setCellValue("K{$r}", $row->hdl);
        $sheet->setCellValue("L{$r}", $row->ldl);

        // "Normal", or the text written under "Others"
        $this->text($sheet, "M{$r}", $row->xray_normal === true ? 'Normal' : $row->xray_others);
        $this->text($sheet, "N{$r}", $row->remarks);
    }

    $filename = 'Annual_Medical_Exam_'.($request->filled('year') ? (int) $request->input('year') : 'all_years').'.xlsx';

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
        return $request->validate([
            'emp_id' => ['required', 'integer', 'min:1'],
            'employee_name' => ['required', 'string', 'max:255'],
            'designation' => ['nullable', 'string', 'max:255'],
            'division_id' => ['nullable', 'integer', 'exists:hris.divisions,id'],
            'sex' => ['nullable', Rule::in(['male', 'female'])],
            'age' => ['required', 'integer', 'between:18,100'],
            'exam_date' => ['required', 'date'],
            'glucose' => ['nullable', 'numeric', 'between:0,60'],
            'hba1c' => ['nullable', 'numeric', 'between:0,25'],
            'cholesterol' => ['nullable', 'numeric', 'between:0,30'],
            'triglyceride' => ['nullable', 'numeric', 'between:0,50'],
            'hdl' => ['nullable', 'numeric', 'between:0,10'],
            'ldl' => ['nullable', 'numeric', 'between:0,20'],
            'xray_normal' => ['nullable', 'boolean'],
            'xray_others' => ['nullable', 'string', 'max:255'],
            'remarks' => ['nullable', 'string', 'max:2000'],
            // TODO: set encoded_by from the logged-in user once token login is added
            'encoded_by' => ['nullable', 'string', 'max:100'],
        ]);
    }

    private function duplicateExists(int $empId, int $year, ?int $ignoreId = null): bool
    {
        return AnnualMedicalExam::where('emp_id', $empId)
            ->where('year', $year)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();
    }

    private function duplicateResponse(): JsonResponse
    {
        return response()->json([
            'message' => 'This employee already has an annual medical exam for that year.',
        ], 422);
    }
}
