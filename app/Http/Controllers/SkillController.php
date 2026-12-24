<?php

namespace App\Http\Controllers;

use App\Enums\SkillLevel;
use App\Models\EmployeeSkill;
use App\Models\Skill;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The skills matrix (7.2): employees × skills, on a 4-level scale. HR keeps
 * the list of skills and sets any level; a manager (or today's delegate) sets
 * their team's on « Formations ». Nobody sets their own.
 */
class SkillController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Admin/Skills', [
            'matrix' => self::matrix(User::active()->orderBy('name')->get()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Skill::create($request->validate(['name' => ['required', 'string', 'max:100', Skill::uniqueInCompany('name')]], [], ['name' => 'compétence']));

        return back()->with('success', 'Compétence ajoutée.');
    }

    public function update(Request $request, Skill $skill): RedirectResponse
    {
        $skill->update($request->validate(['name' => ['required', 'string', 'max:100', Skill::uniqueInCompany('name')->ignore($skill->id)]], [], ['name' => 'compétence']));

        return back()->with('success', 'Compétence renommée.');
    }

    public function destroy(Skill $skill): RedirectResponse
    {
        $skill->delete();

        return back()->with('success', 'Compétence supprimée.');
    }

    /** Sets (or, with an empty level, clears) an employee's level. */
    public function assess(Request $request, Skill $skill, User $user): RedirectResponse
    {
        $by = $request->user();
        abort_if($user->is($by), 403);
        abort_unless($by->isHr() || ($user->manager_id !== null && ($user->manager_id === $by->id || in_array($user->manager_id, $by->delegatingManagerIds(), true))), 403);

        $validated = $request->validate(['level' => ['nullable', Rule::enum(SkillLevel::class)]], [], ['level' => 'niveau']);
        EmployeeSkill::assess($user, $skill, isset($validated['level']) ? SkillLevel::from((int) $validated['level']) : null, $by);

        return back();
    }

    /**
     * @param  EloquentCollection<int, User>  $people
     * @return array{skills: Collection, levels: list<array{value: int, label: string}>, people: Collection}
     */
    public static function matrix(EloquentCollection $people): array
    {
        $people->loadMissing('department:id,name');
        $levels = EmployeeSkill::whereIn('user_id', $people->pluck('id'))->get()->groupBy('user_id');

        return [
            'skills' => Skill::orderBy('name')->get(['id', 'name']),
            'levels' => SkillLevel::options(),
            'people' => $people->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'department' => $user->department?->name,
                'levels' => (object) ($levels[$user->id] ?? collect())->mapWithKeys(fn (EmployeeSkill $s) => [$s->skill_id => $s->level->value])->all(),
            ])->values(),
        ];
    }
}
