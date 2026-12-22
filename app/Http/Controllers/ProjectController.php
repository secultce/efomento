<?php

namespace App\Http\Controllers;

use App\Enums\AccountType;
use App\Enums\AgentStatus;
use App\Enums\CgeAtendeStatus;
use App\Enums\DeliberationType;
use App\Enums\DocumentType;
use App\Enums\InstrumentType;
use App\Enums\MonitoringReportRequestDeadline;
use App\Enums\OpeningStatus;
use App\Enums\ProjectStageSlug;
use App\Enums\ProjectStageStatus;
use App\Enums\ReportStatus;
use App\Enums\Role;
use App\Http\Requests\Project\AssignExpenseNatureRequest;
use App\Http\Requests\Project\CreateProjectDocumentRequest;
use App\Http\Resources\DocumentResource;
use App\Http\Resources\ProjectResource;
use App\Models\Bank;
use App\Models\Notice;
use App\Models\Project;
use App\Models\ProjectStage;
use App\Models\User;
use App\Services\Documents\DocumentPlaceholderResolver;
use App\Services\LegalAnalysisService;
use App\Services\ProjectDocumentService;
use App\Services\ProjectExpenseNatureService;
use App\Services\ProjectSupervisorService;
use App\Services\RegistrationPhaseFilesService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ProjectController extends Controller
{
    public function __construct(
        private readonly DocumentPlaceholderResolver $placeholderResolver,
        private readonly LegalAnalysisService $legalAnalysisService,
        private readonly RegistrationPhaseFilesService $phaseFiles,
    ) {}

    public function index(Request $request, Notice $notice, ProjectExpenseNatureService $expenseNatureService)
    {
        $projectsQuery = $notice->projects()
            ->with([
                'agent',
                'agent.latestSnapshot',
                'category',
                'opening',
                'opening.bank',
                'opening.supervisors',
                'opening.principalSupervisor.user',
                'documents',
                'documents.project.agent.latestSnapshot',
                'documents.project.notice',
                'documents.project.notice.budgetAllocations',
                'documents.project.opening.principalSupervisor.user',
                'documents.project.opening.bank',
                'documents.project.budgets.installments.budgetAllocation',
                'currentStage',
                'monitoring',
                'budgets',
                'budgets.installments',
                'budgets.installments.budgetAllocation',
            ])
            ->search($request->search);

        $phaseCountQuery = $notice->projects()
            ->search($request->search);

        $projectsQuery->filterPhase($request->phase);

        $projects = $projectsQuery->get();
        $projects->flatMap->documents
            ->each(fn ($document) => $this->placeholderResolver->prepare($document));

        $noticeDocuments = $notice->documents()
            ->whereNull('project_id')
            ->whereIn('type', [DocumentType::PI, DocumentType::JR])
            ->with(['images', 'notice'])
            ->get()
            ->each(fn ($document) => $this->placeholderResolver->prepare($document));

        return Inertia::render('Projects', [
            'notice' => $notice,

            'projects' => ProjectResource::collection(
                $projects
            )->resolve(),

            'noticeDocuments' => DocumentResource::collection($noticeDocuments)->resolve(),

            'filters' => $request->only([
                'phase',
                'search',
            ]),

            'instrumentTypes' => InstrumentType::values(),

            'monitoringReportRequestDeadlines' => MonitoringReportRequestDeadline::options(),

            'phases' => collect(ProjectStageSlug::cases())
                ->reject(function ($stage) {
                    return $stage === ProjectStageSlug::PRESTACAO_DE_CONTAS;
                })
                ->map(function ($stage) use ($phaseCountQuery) {
                    return [
                        'value' => $stage->value,

                        'title' => $stage->alternativeLabel(),

                        'total' => (clone $phaseCountQuery)
                            ->whereHas('stages', function ($q) use ($stage) {
                                $q->where('slug', $stage)
                                    ->where(
                                        'status',
                                        ProjectStageStatus::EM_ANDAMENTO
                                    );
                            })
                            ->count(),
                    ];
                }),

            'supervisorsAvailable' => User::role(Role::monitoringRoles())
                ->select('id', 'name')
                ->get(),

            'totalProjects' => (clone $phaseCountQuery)->count(),

            'monitoringReportsCount' => $notice->projects()->whereHas('monitoring')->count(),

            'hasBudgetAllocations' => $notice->budgetAllocations()->exists(),

            'availableExpenseNatures' => $expenseNatureService->availableOptions($notice),
        ]);
    }

    public function projectDetail(Request $request, Notice $notice, Project $project, ProjectExpenseNatureService $expenseNatureService)
    {
        $project->load([
            'notice',
            'notice.budgetAllocations',
            'agent',
            'category',
            'opening',
            'opening.bank',
            'opening.supervisors' => function ($q) {
                $q->whereNull('removed_at')
                    ->orderByRaw("CASE type WHEN 'principal' THEN 0 WHEN 'alternate' THEN 1 ELSE 2 END");
            },
            'opening.supervisors.user',
            'documents',
            'documents.images',
            'budgets',
            'budgets.installments',
            'budgets.installments.budgetAllocation',
            'monitoring',
            'formalizations',
            'formalizations.files',
            'agent.latestSnapshot',
            'collective',
            'collective.latestSnapshot',
            'monitoringSnapshot',
            'stages',
            'registrationPhases' => fn ($q) => $q->orderBy('phase_order'),
        ]);

        $this->phaseFiles->attachLocalFiles($project);

        $project->documents->each(function ($document) use ($project) {
            $document->setRelation('project', $project);
            $this->placeholderResolver->prepare($document);
        });
        $currentStage = $project->currentStage;

        // As consultas ficam em closures para não rodarem nos recarregamentos parciais, como o das props adiadas.
        return Inertia::render('ProjectDetails', [
            'project' => (new ProjectResource($project))->resolve(),
            'supervisorsAvailable' => fn () => User::role(Role::monitoringRoles())
                ->select('id', 'name', 'registration_number')
                ->get(),
            'requiredOpeningDocuments' => collect(DocumentType::requiredForOpeningAdvance())
                ->map(fn (DocumentType $type) => ['type' => $type->value, 'label' => $type->fullLabel()])
                ->all(),
            'usersAvailableForFormalization' => fn () => User::role(Role::formalizationRoles())
                ->select('id', 'name', 'registration_number')
                ->get(),
            'legalAnalysis' => Inertia::defer(fn () => $this->legalAnalysisService->analysisPayload($project)),
            'agentStatus' => AgentStatus::options(),
            'accountType' => AccountType::options(),
            'expenseNature' => $expenseNatureService->availableOptions($project->notice),
            'banks' => fn () => Bank::orderByRaw('code IS NULL')
                ->orderBy('code')
                ->orderBy('name')
                ->get(['id', 'code', 'name', 'short_name']),
            'reportStatus' => ReportStatus::options(),
            'deliberation' => DeliberationType::options(),
            'cgeAtendeStatus' => CgeAtendeStatus::options(),
            'openingStatus' => OpeningStatus::options(),
            'currentStage' => $currentStage,
            'stageAlternativeLabels' => ProjectStageSlug::alternativeLabels(),
            'canReturn' => $this->userCanActOnStage($currentStage),
            'canAdvance' => $this->userCanActOnStage($currentStage),
            'initialTab' => $request->get('tab', 'opening'),
        ]);
    }

    public function assignExpenseNature(
        AssignExpenseNatureRequest $request,
        ProjectExpenseNatureService $service
    ) {
        $service->assign(
            $request->validated('selected_projects'),
            $request->expenseNature(),
        );

        return back()->with('success', 'Natureza da despesa atribuída com sucesso!');
    }

    public function assignProjectSupervisor(Request $request, ProjectSupervisorService $service)
    {
        $data = $request->validate([
            'selected_projects' => 'required|array',
            'selected_projects.*' => 'exists:projects,id',

            'selected_supervisors' => 'required|array',
            'selected_supervisors.*' => 'exists:users,id',
        ]);

        $service->assign(
            $data['selected_projects'],
            $data['selected_supervisors']
        );

        return back()->with('success', 'Fiscais atribuídos com sucesso!');
    }

    public function createDocument(CreateProjectDocumentRequest $request, ProjectDocumentService $service)
    {
        $data = $request->validated();
        $type = DocumentType::from($data['type']);

        if ($type->isNoticeLevel()) {
            $service->createNoticeDocument(
                notice: Notice::findOrFail($data['notice_id']),
                content: $data['content'],
                headerImages: $data['header_images'] ?? [],
                footerImages: $data['footer_images'] ?? [],
                type: $type,
                headerLayout: $data['header_layout'] ?? 'none',
                footerLayout: $data['footer_layout'] ?? 'none',
            );
        } else {
            $service->createDocument(
                selectedProjects: $data['selected_projects'],
                content: $data['content'],
                headerImages: $data['header_images'] ?? [],
                footerImages: $data['footer_images'] ?? [],
                type: $type,
                headerLayout: $data['header_layout'] ?? 'none',
                footerLayout: $data['footer_layout'] ?? 'none',
            );
        }

        return back()->with(
            'success',
            'Documento criado com sucesso! Você pode editá-lo ou baixá-lo na seção de documentos.'
        );
    }

    private function userCanActOnStage(?ProjectStage $currentStage): bool
    {
        return $currentStage
            ? auth()->user()->hasAnyRole($currentStage->responsible_sector)
            : false;
    }
}
