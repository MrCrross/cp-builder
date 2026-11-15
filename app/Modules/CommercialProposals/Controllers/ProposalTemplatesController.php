<?php

namespace App\Modules\CommercialProposals\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CommercialProposals\Models\ProposalTemplate;
use App\Modules\CommercialProposals\Requests\StoreProposalTemplateRequest;
use App\Modules\CommercialProposals\Requests\UpdateProposalTemplateRequest;
use App\Support\Audit\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ProposalTemplatesController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', ProposalTemplate::class);

        /** @var array{search?: ?string, sort?: ?string, sort_dir?: ?string} $validated */
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'sort' => ['nullable', 'string', 'max:20'],
            'sort_dir' => ['nullable', 'string', 'max:4'],
        ]);

        // Whitelist-сортировка (паттерн этапа 1); дефолт — название asc.
        $sortDir = ($validated['sort_dir'] ?? null) === 'desc' ? 'desc' : 'asc';

        $sortColumn = match ($validated['sort'] ?? null) {
            'default_title' => 'default_title',
            default => 'name',
        };

        $templates = ProposalTemplate::query()
            ->orderBy($sortColumn, $sortDir)
            ->orderBy('id', $sortDir);

        if (($validated['search'] ?? '') !== '') {
            $search = $validated['search'];

            $templates->where(function ($query) use ($search) {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('default_title', 'like', "%{$search}%");
            });
        }

        return Inertia::render('templates/TemplatesPage', [
            'templates' => $templates
                ->get(['id', 'name', 'description', 'default_title', 'active'])
                ->values(),
            'filters' => [
                'search' => $validated['search'] ?? null,
                'sort' => $validated['sort'] ?? null,
                'sort_dir' => $validated['sort_dir'] ?? null,
            ],
        ]);
    }

    public function store(StoreProposalTemplateRequest $request): RedirectResponse
    {
        $template = ProposalTemplate::query()->create([
            ...$request->safe()->except('default_content'),
            'default_content' => $request->input('default_content') ?? ['items' => [], 'sections' => []],
        ]);

        Audit::record($request->user(), 'template.created', $template, [], ['name' => $template->name]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Шаблон создан.')]);

        return back();
    }

    public function update(UpdateProposalTemplateRequest $request, ProposalTemplate $template): RedirectResponse
    {
        $template->fill($request->safe()->except('default_content'));

        if ($request->has('default_content')) {
            $template->default_content = $request->input('default_content');
        }

        $template->save();

        Audit::record($request->user(), 'template.updated', $template, [], ['name' => $template->name]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Шаблон обновлён.')]);

        return back();
    }

    public function destroy(ProposalTemplate $template): RedirectResponse
    {
        Gate::authorize('manage', $template);

        $template->delete(); // proposals.template_id — on delete set null (§8.3)

        Audit::record(request()->user(), 'template.deleted', null, [], ['name' => $template->name]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Шаблон удалён.')]);

        return back();
    }
}
