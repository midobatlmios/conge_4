<?php

namespace App\Http\Controllers;

use App\Enums\DocumentCategory;
use App\Models\Department;
use App\Models\EmployeeDocument;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * « Documents »: every document of the employees' folders, searched by title,
 * type, tag, file name or employee (Admin, RH and Paie, who read every
 * folder). Only the folders: leave certificates and the files of disciplinary
 * cases, medical visits and accidents have stricter access and are not here.
 */
class DocumentSearchController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', Rule::enum(DocumentCategory::class)],
            'tag' => ['nullable', 'string', 'max:30'],
            'department' => ['nullable', 'integer'],
            'people' => ['nullable', 'in:active,former'],
            'expiry' => ['nullable', 'in:expired,soon'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $documents = $this->search($filters)
            ->with(['user:id,name,deactivated_at,department_id', 'user.department:id,name'])
            ->latest('file_added_at')->latest('id')
            ->paginate(50)
            ->withQueryString()
            ->through(fn (EmployeeDocument $document) => [
                ...$document->present(),
                'user_id' => $document->user_id,
                'employee' => $document->user?->name,
                'department' => $document->user?->department?->name,
                'former' => $document->user?->deactivated_at !== null,
            ]);

        return Inertia::render('Admin/Documents', [
            'documents' => $documents,
            'filters' => (object) array_filter($filters, fn ($value) => $value !== null),
            'categories' => DocumentCategory::options(),
            'tags' => EmployeeDocument::knownTags(),
            'departments' => Department::orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<EmployeeDocument>
     */
    private function search(array $filters): Builder
    {
        $query = EmployeeDocument::query();

        // Every word must be found: in the document, or in the employee's name.
        $words = preg_split('/\s+/', EmployeeDocument::searchable([$filters['q'] ?? '']), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        // Compared here, so accents are ignored whatever the database does.
        $names = $words === [] ? collect() : User::query()->pluck('name', 'id')->map(fn (string $name) => EmployeeDocument::searchable([$name]));
        foreach ($words as $word) {
            $query->where(fn (Builder $q) => $q
                // Not LIKE: "%" and "_" are ordinary characters here.
                ->whereRaw('instr(employee_documents.search, ?) > 0', [$word])
                ->orWhereIn('user_id', $names->filter(fn (string $name) => str_contains($name, $word))->keys()));
        }

        // The document's date, or the day it was added when it has none.
        $date = 'date(coalesce(employee_documents.document_date, employee_documents.file_added_at))';

        return $query
            ->when($filters['type'] ?? null, fn (Builder $q, $type) => $q->where('category', $type))
            ->when($filters['tag'] ?? null, fn (Builder $q, $tag) => $q->whereJsonContains('tags', $tag))
            ->when($filters['department'] ?? null, fn (Builder $q, $id) => $q->whereHas('user', fn (Builder $user) => $user->where('department_id', $id)))
            ->when($filters['people'] ?? null, fn (Builder $q, $people) => $q->whereHas('user', fn (Builder $user) => $people === 'former'
                ? $user->whereNotNull('deactivated_at') : $user->whereNull('deactivated_at')))
            ->when($filters['expiry'] ?? null, fn (Builder $q, $expiry) => $expiry === 'expired'
                ? $q->whereDate('expires_on', '<', today())
                : $q->needsRenewal()->whereDate('expires_on', '>=', today()))
            ->when($filters['from'] ?? null, fn (Builder $q, $from) => $q->whereRaw("{$date} >= ?", [$from]))
            ->when($filters['to'] ?? null, fn (Builder $q, $to) => $q->whereRaw("{$date} <= ?", [$to]));
    }
}
